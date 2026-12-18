<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Barcode;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Inventory\Support\StockService;
use App\Modules\Pos\Models\Sale;
use App\Modules\Pos\Models\SyncError;
use App\Modules\Pos\Support\Gst;
use App\Modules\Pos\Support\PosPin;
use App\Modules\Stores\Models\Register;
use App\Modules\Stores\Models\Store;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The till's sync API (/api/pos/v1): activation, bootstrap, pull, push, and the offline rules:
 * a UUID is stored once, returns wait for their sale, problems are flagged and never dropped.
 */
class PosSyncTest extends TestCase
{
    private Store $store;

    private Register $register;

    private User $cashier;

    private Variant $shirt;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 10:00:00');

        $this->store = Store::create(['code' => 'DEL1', 'name' => 'Delhi', 'state_code' => '07']);
        $this->register = Register::create(['store_id' => $this->store->id, 'code' => 'T1', 'name' => 'Front counter']);
        $this->cashier = $this->superAdmin();
        $this->store->users()->attach($this->cashier);
        PosPin::set($this->cashier, '1234');

        $gst = TaxRate::create(['name' => 'GST 5%', 'rate_bp' => 500]);
        $product = Product::create(['name' => 'Cotton shirt', 'hsn_code' => '6205', 'tax_rate_id' => $gst->id]);
        $this->shirt = Variant::create(['product_id' => $product->id, 'sku' => 'SHIRT-BL-M', 'name' => 'Blue / M', 'price' => 105000, 'cost' => 60000]);
        Barcode::create(['variant_id' => $this->shirt->id, 'barcode' => '8901234567890']);
        app(StockService::class)->move($this->store->id, $this->shirt->id, '10', 'opening');

        $code = $this->register->newActivationCode();
        $this->token = $this->postJson('/api/pos/v1/activate', ['code' => $code])->assertOk()->json('token');
    }

    private function till(): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token);
    }

    /** A sale of $qty shirts, built exactly as the till builds it. */
    private function sale(int $qty = 2, ?int $number = 1, array $override = []): array
    {
        $amount = 105000 * $qty;
        $gst = Gst::line($amount, 500, 0, true, false);

        return array_replace_recursive([
            'id' => (string) Str::uuid(),
            'invoice_no' => 'DEL1-T1-2627-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT),
            'cashier_id' => $this->cashier->id,
            'sold_at' => '2026-12-18T09:30:00+05:30',
            'subtotal' => $amount, 'discount_total' => 0, 'taxable_total' => $gst['taxable_value'], 'cgst_total' => $gst['cgst'], 'sgst_total' => $gst['sgst'],
            'igst_total' => 0, 'cess_total' => 0, 'round_off' => 0, 'total' => $amount, 'paid_total' => $amount, 'change_given' => 0,
            'lines' => [[
                'id' => (string) Str::uuid(), 'line_no' => 1, 'variant_id' => $this->shirt->id, 'name' => 'Cotton shirt · Blue / M', 'sku' => 'SHIRT-BL-M',
                'hsn_code' => '6205', 'quantity' => $qty, 'unit_price' => 105000, 'list_price' => 105000, 'discount' => 0, 'tax_rate_bp' => 500, 'cess_bp' => 0,
            ] + $gst],
            'payments' => [['id' => (string) Str::uuid(), 'method' => 'cash', 'amount' => $amount]],
        ], $override);
    }

    private function push(array $records): array
    {
        return $this->till()->postJson('/api/pos/v1/push', ['batch_id' => (string) Str::uuid(), 'records' => $records])->assertOk()->json('results');
    }

    public function test_activation_code_is_one_time_and_only_till_tokens_use_the_api(): void
    {
        $this->postJson('/api/pos/v1/activate', ['code' => 'ABCDEFGH'])->assertStatus(422);
        $this->assertNull($this->register->fresh()->activation_code_hash, 'the code is used up');
        $this->assertNotNull($this->register->fresh()->activated_at);

        // A staff API token cannot call the till API, and a till token cannot call the staff API.
        $staffToken = $this->cashier->createToken('x', ['read', 'write'])->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$staffToken)->getJson('/api/pos/v1/bootstrap')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->till()->getJson('/api/v1/faqs')->assertForbidden();
    }

    public function test_bootstrap_sends_catalog_stock_staff_and_series_but_never_cost(): void
    {
        $res = $this->till()->getJson('/api/pos/v1/bootstrap')->assertOk();

        $res->assertJsonPath('store.code', 'DEL1')
            ->assertJsonPath('register.code', 'T1')
            ->assertJsonPath('series.sale.prefix', 'DEL1-T1-2627-')
            ->assertJsonPath('series.credit_note.prefix', 'CN-DEL1-T1-2627-')
            ->assertJsonPath('data.variants.0.sku', 'SHIRT-BL-M')
            ->assertJsonPath('data.barcodes.0.barcode', '8901234567890')
            ->assertJsonPath('data.staff.0.id', $this->cashier->id)
            ->assertJsonPath('has_more', false);
        $this->assertSame(10.0, (float) $res->json('data.stock.0.quantity'));
        $this->assertArrayNotHasKey('cost', $res->json('data.variants.0'));
        $this->assertSame(PosPin::hash('1234', $res->json('data.staff.0.pin_salt')), $res->json('data.staff.0.pin_hash'));
    }

    public function test_pull_returns_only_changes_and_deletions(): void
    {
        $cursors = $this->till()->getJson('/api/pos/v1/bootstrap')->json('cursors');

        $this->travel(1)->minutes();
        $this->shirt->update(['price' => 99000]);
        $other = Variant::create(['product_id' => $this->shirt->product_id, 'sku' => 'SHIRT-BL-L', 'name' => 'Blue / L', 'price' => 105000]);
        $other->delete();

        $data = $this->till()->getJson('/api/pos/v1/pull?'.http_build_query(['cursors' => $cursors]))->assertOk()->json('data');

        $this->assertCount(2, $data['variants']);
        $this->assertSame(99000, (int) collect($data['variants'])->firstWhere('sku', 'SHIRT-BL-M')['price']);
        $this->assertNotNull(collect($data['variants'])->firstWhere('sku', 'SHIRT-BL-L')['deleted_at']);
        $this->assertSame([], $data['categories']);
    }

    public function test_push_stores_a_sale_once_moves_stock_and_raises_the_series(): void
    {
        $sale = $this->sale(2, 7);

        $this->assertSame('ok', $this->push([['type' => 'sale', 'data' => $sale]])[0]['status']);
        $this->assertSame('duplicate', $this->push([['type' => 'sale', 'data' => $sale]])[0]['status'], 'resending is safe');

        $this->assertSame(1, Sale::count());
        $stored = Sale::with('lines', 'payments')->find($sale['id']);
        $this->assertSame(210000, $stored->total);
        $this->assertCount(1, $stored->lines);
        $this->assertSame(8.0, (float) app(StockService::class)->quantity($this->store->id, $this->shirt->id));
        $this->assertSame(7, $this->register->seriesFor('sale')->last_number);
        $this->assertNotNull($this->register->fresh()->last_synced_at);
    }

    public function test_stock_can_go_negative_and_the_sale_is_kept(): void
    {
        $this->assertSame('ok', $this->push([['type' => 'sale', 'data' => $this->sale(12)]])[0]['status']);
        $this->assertSame(-2.0, (float) app(StockService::class)->quantity($this->store->id, $this->shirt->id));
    }

    public function test_returns_wait_for_their_sale_and_cannot_exceed_what_was_sold(): void
    {
        $sale = $this->sale(2);
        $gst = Gst::line(105000, 500, 0, true, false);
        $return = fn (float $qty, int $n) => [
            'id' => (string) Str::uuid(), 'original_sale_id' => $sale['id'], 'credit_note_no' => 'CN-DEL1-T1-2627-00000'.$n,
            'cashier_id' => $this->cashier->id, 'reason' => 'Wrong size', 'refund_method' => 'cash', 'returned_at' => '2026-12-18T09:45:00+05:30',
            'taxable_total' => $gst['taxable_value'], 'cgst_total' => $gst['cgst'], 'sgst_total' => $gst['sgst'], 'igst_total' => 0, 'cess_total' => 0, 'total' => 105000,
            'lines' => [['id' => (string) Str::uuid(), 'sale_line_id' => $sale['lines'][0]['id'], 'quantity' => $qty, 'restock' => true,
                'taxable_value' => $gst['taxable_value'], 'cgst' => $gst['cgst'], 'sgst' => $gst['sgst'], 'igst' => 0, 'cess' => 0, 'amount' => 105000]],
        ];

        // Sale made on another till that is still offline: the return waits.
        $this->assertSame('retry', $this->push([['type' => 'return', 'data' => $return(1, 1)]])[0]['status']);

        // In one batch the sale is stored first, whatever order the till sent.
        $results = $this->push([['type' => 'return', 'data' => $return(1, 1)], ['type' => 'sale', 'data' => $sale]]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame('partly_returned', Sale::find($sale['id'])->status);
        $this->assertSame(9.0, (float) app(StockService::class)->quantity($this->store->id, $this->shirt->id));

        // Only 1 left to return.
        $bad = $this->push([['type' => 'return', 'data' => $return(2, 2)]])[0];
        $this->assertSame('error', $bad['status']);
        $this->assertStringContainsString('only 1 is left', $bad['message']);

        $this->assertSame('ok', $this->push([['type' => 'return', 'data' => $return(1, 3)]])[0]['status']);
        $this->assertSame('returned', Sale::find($sale['id'])->status);
    }

    public function test_problems_are_flagged_never_dropped(): void
    {
        // Another till's invoice number.
        $wrong = $this->push([['type' => 'sale', 'data' => $this->sale(1, 1, ['invoice_no' => 'DEL1-T2-2627-000001'])]])[0];
        $this->assertSame('error', $wrong['status']);
        $this->assertSame(0, Sale::count());

        // GST worked out differently: the sale is kept as charged, and flagged.
        $odd = $this->sale(1, 2);
        $odd['lines'][0]['cgst'] += 50;
        $odd['lines'][0]['taxable_value'] -= 50;
        $this->assertSame('ok', $this->push([['type' => 'sale', 'data' => $odd]])[0]['status']);

        $this->assertSame(2, SyncError::count());
        $this->assertStringContainsString('GST check', SyncError::latest('id')->first()->error);
    }

    public function test_shift_open_then_close_and_void_returns_stock(): void
    {
        $shift = ['id' => (string) Str::uuid(), 'opened_by' => $this->cashier->id, 'opened_at' => '2026-12-18T09:00:00+05:30', 'opening_float' => 200000, 'status' => 'open'];
        $this->assertSame('ok', $this->push([['type' => 'shift', 'data' => $shift]])[0]['status']);
        $sale = $this->sale(3, 1, ['shift_id' => $shift['id']]);
        $this->push([['type' => 'sale', 'data' => $sale]]);

        $closed = $shift + ['closed_by' => $this->cashier->id, 'closed_at' => '2026-12-18T18:00:00+05:30', 'expected_cash' => 515000, 'counted_cash' => 515000, 'difference' => 0];
        $closed['status'] = 'closed';
        $this->assertSame('ok', $this->push([['type' => 'shift', 'data' => $closed]])[0]['status']);
        $this->assertSame('duplicate', $this->push([['type' => 'shift', 'data' => $closed]])[0]['status']);

        $void = ['sale_id' => $sale['id'], 'voided_by' => $this->cashier->id, 'voided_at' => '2026-12-18T09:40:00+05:30', 'reason' => 'Wrong bill'];
        $this->assertSame('ok', $this->push([['type' => 'void', 'data' => $void]])[0]['status']);
        $this->assertSame('voided', Sale::find($sale['id'])->status);
        $this->assertSame(10.0, (float) app(StockService::class)->quantity($this->store->id, $this->shirt->id));
    }

    public function test_a_disabled_till_is_told_to_wipe_its_data(): void
    {
        $this->register->update(['status' => 'disabled']);
        $this->till()->getJson('/api/pos/v1/pull')->assertStatus(401)->assertJsonPath('wipe', true);
    }

    public function test_gst_rules(): void
    {
        // ₹1,050 inclusive of 5%: taxable ₹1,000, ₹25 + ₹25.
        $this->assertSame(['taxable_value' => 100000, 'cgst' => 2500, 'sgst' => 2500, 'igst' => 0, 'cess' => 0, 'line_total' => 105000], Gst::line(105000, 500, 0, true, false));
        // Another state: all IGST.
        $this->assertSame(5000, Gst::line(105000, 500, 0, true, true)['igst']);
        // Exclusive price: tax is added.
        $this->assertSame(118000, Gst::line(100000, 1800, 0, false, false)['line_total']);
        $this->assertTrue(Gst::interState('07', '29ABCDE1234F1Z5'));
        $this->assertFalse(Gst::interState('07', '07ABCDE1234F1Z5'));
    }

    public function test_the_till_app_files_load_and_only_known_files_are_served(): void
    {
        $this->get('/pos')->assertOk()->assertSee('till.js')->assertHeader('Content-Security-Policy')->assertSee('Set up this till');
        $this->get('/pos/assets/till.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
        $this->get('/pos/assets/secret.js')->assertNotFound();
        $this->get('/pos/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/pos')->assertDontSee('__VERSION__');
        $this->get('/pos/manifest.webmanifest')->assertOk()->assertJsonPath('start_url', '/pos');
    }
}
