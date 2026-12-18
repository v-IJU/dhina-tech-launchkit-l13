<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Inventory\Support\StockService;
use App\Modules\Pos\Support\Gst;
use App\Modules\Pos\Support\PosPin;
use App\Modules\Stores\Models\Register;
use App\Modules\Stores\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * What the back office uses to check offline selling: price history and the "Price check" report,
 * the recount banner for stock below zero, store settings reaching tills, and the oversell permission.
 */
class PosChecksTest extends TestCase
{
    private Store $store;

    private Variant $shirt;

    private User $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 10:00:00'); // UTC

        $this->store = Store::create(['code' => 'DEL1', 'name' => 'Delhi', 'state_code' => '07', 'allow_negative_stock' => false]);
        $register = Register::create(['store_id' => $this->store->id, 'code' => 'T1', 'name' => 'Front counter']);
        $this->admin = $this->superAdmin();
        $this->store->users()->attach($this->admin);
        PosPin::set($this->admin, '1234');

        $gst = TaxRate::create(['name' => 'GST 5%', 'rate_bp' => 500]);
        $product = Product::create(['name' => 'Cotton shirt', 'hsn_code' => '6205', 'tax_rate_id' => $gst->id]);
        $this->shirt = Variant::create(['product_id' => $product->id, 'sku' => 'SHIRT-M', 'name' => 'M', 'price' => 105000]);
        app(StockService::class)->move($this->store->id, $this->shirt->id, '5', 'opening');

        $this->token = $this->postJson('/api/pos/v1/activate', ['code' => $register->newActivationCode()])->assertOk()->json('token');
    }

    /** One shirt sold at $unit, with the till's catalog price $list, at $soldAtUtc. */
    private function sell(int $number, string $soldAtUtc, int $unit, int $list): void
    {
        $gst = Gst::line($unit, 500, 0, true, false);
        $sale = [
            'id' => (string) Str::uuid(), 'invoice_no' => 'DEL1-T1-2627-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT),
            'cashier_id' => $this->admin->id, 'sold_at' => $soldAtUtc,
            'subtotal' => $unit, 'discount_total' => 0, 'taxable_total' => $gst['taxable_value'], 'cgst_total' => $gst['cgst'], 'sgst_total' => $gst['sgst'],
            'igst_total' => 0, 'cess_total' => 0, 'round_off' => 0, 'total' => $unit, 'paid_total' => $unit, 'change_given' => 0,
            'lines' => [[
                'id' => (string) Str::uuid(), 'line_no' => 1, 'variant_id' => $this->shirt->id, 'name' => 'Cotton shirt · M', 'sku' => 'SHIRT-M',
                'hsn_code' => '6205', 'quantity' => 1, 'unit_price' => $unit, 'list_price' => $list, 'discount' => 0, 'tax_rate_bp' => 500, 'cess_bp' => 0,
            ] + $gst],
            'payments' => [['id' => (string) Str::uuid(), 'method' => 'cash', 'amount' => $unit]],
        ];
        $result = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/pos/v1/push', ['batch_id' => (string) Str::uuid(), 'records' => [['type' => 'sale', 'data' => $sale]]])
            ->assertOk()->json('results.0.status');
        $this->assertSame('ok', $result);
    }

    /** Back to the admin panel after calling the till API (drop the till's token and auth state). */
    private function asAdmin(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'web');
    }

    public function test_price_changes_are_kept_with_their_time(): void
    {
        $this->travelTo('2026-12-18 11:00:00');
        $this->shirt->update(['price' => 110000]);
        $this->shirt->update(['name' => 'Medium']); // no price change: no history row

        $history = DB::table('catalog_price_history')->where('variant_id', $this->shirt->id)->orderBy('id')->get();
        $this->assertSame([105000, 110000], $history->pluck('price')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(105000, (int) $history[1]->previous_price);
        $this->assertStringStartsWith('2026-12-18 11:00:00', $history[1]->changed_at);
    }

    public function test_price_check_lists_old_price_and_till_price_changes_only(): void
    {
        $this->sell(1, '2026-12-18T10:30:00Z', 105000, 105000);          // right price at that time: not listed

        $this->travelTo('2026-12-18 11:00:00');
        $this->shirt->update(['price' => 110000]);

        $this->sell(2, '2026-12-18T11:30:00Z', 105000, 105000);          // offline till still had ₹1,050: old price
        $this->sell(3, '2026-12-18T11:40:00Z', 100000, 110000);          // staff lowered the price: changed at till

        $this->asAdmin();
        $page = $this->get(route('admin.pos.price-check.index'))->assertOk();
        $page->assertDontSee('DEL1-T1-2627-000001')->assertSee('DEL1-T1-2627-000002')->assertSee('DEL1-T1-2627-000003');
        $page->assertSee('Old price')->assertSee('Changed at till');

        $this->get(route('admin.pos.price-check.index', ['kind' => 'old_price']))->assertOk()
            ->assertSee('DEL1-T1-2627-000002')->assertDontSee('DEL1-T1-2627-000003');
        $this->get(route('admin.pos.price-check.index', ['kind' => 'changed']))->assertOk()
            ->assertSee('DEL1-T1-2627-000003')->assertDontSee('DEL1-T1-2627-000002');
    }

    public function test_stock_below_zero_shows_a_recount_banner(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.inventory.index'))->assertOk()->assertDontSee('Show recount list');

        app(StockService::class)->move($this->store->id, $this->shirt->id, '-7', 'sale');
        $this->get(route('admin.inventory.index'))->assertOk()->assertSee('Show recount list')->assertSee('1 item is below zero', false);
        $this->get(route('admin.inventory.index', ['level' => 'negative']))->assertOk()->assertSee('SHIRT-M')->assertDontSee('Show recount list');
    }

    public function test_store_settings_and_the_oversell_permission_reach_the_till(): void
    {
        $till = $this->withHeader('Authorization', 'Bearer '.$this->token);
        $this->assertFalse($till->getJson('/api/pos/v1/pull')->assertOk()->json('store.allow_negative_stock'));

        $this->store->update(['allow_negative_stock' => true, 'receipt_footer' => 'Exchange within 7 days']);
        $pull = $till->getJson('/api/pos/v1/pull')->assertOk();
        $this->assertTrue($pull->json('store.allow_negative_stock'));
        $this->assertSame('Exchange within 7 days', $pull->json('store.receipt_footer'));
        $this->assertNull($pull->json('series'), 'a normal pull never resets the bill numbers');

        // A cashier with only "sell" gets no oversell; a manager role with it does.
        $cashier = User::factory()->create(['status' => 'active']);
        $cashier->assignRole(Role::findOrCreate('cashier-test', 'web')->givePermissionTo('pos.sell'));
        $manager = User::factory()->create(['status' => 'active']);
        $manager->assignRole(Role::findOrCreate('manager-test', 'web')->givePermissionTo(['pos.sell', 'pos.oversell']));
        foreach ([$cashier, $manager] as $user) {
            $this->store->users()->attach($user);
            PosPin::set($user, '1111');
        }

        $staff = collect($till->getJson('/api/pos/v1/pull')->json('data.staff'))->keyBy('id');
        $this->assertNotContains('pos.oversell', $staff[$cashier->id]['permissions']);
        $this->assertContains('pos.oversell', $staff[$manager->id]['permissions']);
    }
}
