<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Inventory\Support\StockService;
use App\Modules\Pos\Support\PosPin;
use App\Modules\Stores\Models\Register;
use App\Modules\Stores\Models\Store;
use Tests\TestCase;

/**
 * Back office for the point of sale: stores and tills, catalog, stock, and the sales pages.
 */
class PosAdminTest extends TestCase
{
    public function test_store_tills_staff_and_pins(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'web');

        $this->get(route('admin.stores.create'))->assertOk();
        $this->post(route('admin.stores.store'), [
            'code' => 'del1', 'name' => 'Delhi', 'gstin' => '07abcde1234f1z5', 'state_code' => '07', 'timezone' => 'Asia/Kolkata',
            'max_offline_hours' => 72, 'allow_negative_stock' => 1, 'is_active' => 1,
        ])->assertRedirect();

        $store = Store::where('code', 'DEL1')->firstOrFail();
        $this->assertSame('07ABCDE1234F1Z5', $store->gstin);
        $this->assertSame(['T1'], $store->registers()->pluck('code')->all(), 'a new store gets one till');

        $this->post(route('admin.stores.registers.store', $store), ['code' => 't2', 'name' => 'Back counter'])->assertRedirect();
        $this->post(route('admin.stores.registers.store', $store), ['code' => 'T2', 'name' => 'Again'])->assertSessionHasErrors('code');

        $till = $store->registers()->where('code', 'T2')->firstOrFail();
        $this->post(route('admin.stores.registers.code', $till))->assertSessionHas('activation');
        $code = session('activation')['code'];
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{8}$/', $code);
        $this->assertSame(hash('sha256', $code), $till->fresh()->activation_code_hash);
        $this->get(route('admin.stores.edit', $store))->assertOk()->assertSee($code);

        $this->post(route('admin.stores.staff', $store), ['users' => [$admin->id]])->assertRedirect();
        $this->post(route('admin.stores.staff.pin', [$store, $admin]), ['pin' => '4321', 'pin_confirmation' => '4321'])->assertRedirect();
        $this->assertTrue(PosPin::check($admin->fresh(), '4321'));
        $this->post(route('admin.stores.staff.pin', [$store, $admin]), ['pin' => '12', 'pin_confirmation' => '12'])->assertSessionHasErrors('pin');

        $this->get(route('admin.stores.edit', $store))->assertOk()->assertSee('Back counter')->assertSee('PIN set');
        $this->get(route('admin.stores.index'))->assertOk()->assertSee('Delhi');

        $this->patch(route('admin.stores.registers.toggle', $till))->assertRedirect();
        $this->assertSame('disabled', $till->fresh()->status);
    }

    public function test_products_with_variants_barcodes_and_price_rules(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $gst = TaxRate::create(['name' => 'GST 5%', 'rate_bp' => 500]);
        $cat = Category::create(['name' => 'Shirts']);

        $this->get(route('admin.catalog.products.create'))->assertOk();
        $payload = [
            'name' => 'Cotton shirt', 'category_id' => $cat->id, 'tax_rate_id' => $gst->id, 'hsn_code' => '6205', 'unit' => 'pcs',
            'track_stock' => 1, 'is_active' => 1,
            'variants' => [
                ['sku' => 'SH-M', 'name' => 'M', 'price' => '1,050.00', 'mrp' => '1199', 'cost' => '600', 'barcodes' => '8901, 8902', 'is_active' => 1],
                ['sku' => 'SH-L', 'name' => 'L', 'price' => '1050', 'barcodes' => '', 'is_active' => 1],
            ],
        ];
        $this->post(route('admin.catalog.products.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();

        $product = Product::where('name', 'Cotton shirt')->firstOrFail();
        $m = Variant::where('sku', 'SH-M')->firstOrFail();
        $this->assertSame(105000, $m->price);
        $this->assertSame(['8901', '8902'], $m->barcodes()->orderBy('barcode')->pluck('barcode')->all());

        // Selling price above MRP, a duplicate SKU or a barcode used elsewhere is refused.
        $bad = $payload;
        $bad['variants'][0] += ['id' => $m->id];
        $bad['variants'][1] += ['id' => Variant::where('sku', 'SH-L')->value('id')];
        $bad['variants'][0]['price'] = '1500';
        $this->put(route('admin.catalog.products.update', $product), $bad)->assertSessionHasErrors('variants.0.price');
        $other = Product::create(['name' => 'Tie', 'tax_rate_id' => $gst->id]);
        Variant::create(['product_id' => $other->id, 'sku' => 'TIE', 'price' => 50000])->barcodes()->create(['barcode' => '7777']);
        $bad = $payload;
        $bad['variants'][1]['barcodes'] = '7777';
        $this->post(route('admin.catalog.products.store'), ['name' => 'Copy'] + $bad)->assertSessionHasErrors('variants.0.sku');

        // Remove one variant, change a barcode: removed variants are soft-deleted (old sales keep them).
        $edit = $payload;
        $edit['variants'][0] += ['id' => $m->id];
        $edit['variants'][0]['barcodes'] = '8902, 8903';
        $edit['variants'][1] += ['id' => Variant::where('sku', 'SH-L')->value('id'), 'remove' => 1];
        $this->put(route('admin.catalog.products.update', $product), $edit)->assertRedirect();
        $this->assertSoftDeleted('catalog_variants', ['sku' => 'SH-L']);
        $this->assertSame(['8902', '8903'], $m->barcodes()->orderBy('barcode')->pluck('barcode')->all());

        $this->get(route('admin.catalog.products.index', ['q' => '8903']))->assertOk()->assertSee('Cotton shirt')->assertDontSee('Tie');
        $this->get(route('admin.catalog.products.edit', $product))->assertOk()->assertSee('SH-M');

        // GST rates in use cannot change in place.
        $this->put(route('admin.catalog.tax-rates.update', $gst), ['name' => 'GST 5%', 'rate' => '12', 'is_active' => 1])->assertSessionHas('error');
        $this->get(route('admin.catalog.tax-rates.index'))->assertOk()->assertSee('5%');
        $this->get(route('admin.catalog.categories.index'))->assertOk()->assertSee('Shirts');
    }

    public function test_stock_adjustments_and_history(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'web');
        $store = Store::create(['code' => 'BOM1', 'name' => 'Mumbai']);
        $gst = TaxRate::create(['name' => 'GST 12%', 'rate_bp' => 1200]);
        $v = Variant::create(['product_id' => Product::create(['name' => 'Jeans', 'tax_rate_id' => $gst->id])->id, 'sku' => 'JN-32', 'price' => 199900]);
        $v->barcodes()->create(['barcode' => '5550']);

        $this->get(route('admin.inventory.adjust'))->assertOk();
        $this->post(route('admin.inventory.adjust.store'), ['store_id' => $store->id, 'code' => '5550', 'mode' => 'add', 'quantity' => '20', 'reason' => 'opening'])->assertSessionHas('success');
        $this->post(route('admin.inventory.adjust.store'), ['store_id' => $store->id, 'code' => 'JN-32', 'mode' => 'count', 'quantity' => '18', 'reason' => 'adjustment', 'note' => 'Monthly count'])->assertSessionHas('success');
        $this->post(route('admin.inventory.adjust.store'), ['store_id' => $store->id, 'code' => 'JN-32', 'mode' => 'remove', 'quantity' => '1', 'reason' => 'damage'])->assertSessionHasErrors('note');
        $this->post(route('admin.inventory.adjust.store'), ['store_id' => $store->id, 'code' => 'NOPE', 'mode' => 'add', 'quantity' => '1', 'reason' => 'opening'])->assertSessionHasErrors('code');

        $this->assertSame(18.0, (float) app(StockService::class)->quantity($store->id, $v->id));
        $this->get(route('admin.inventory.index'))->assertOk()->assertSee('JN-32')->assertSee('18');
        $this->get(route('admin.inventory.movements'))->assertOk()->assertSee('Monthly count')->assertSee('-2');

        // The ledger rebuilds the totals.
        \DB::table('stock_levels')->update(['quantity' => 999]);
        $this->artisan('inventory:rebuild')->assertSuccessful();
        $this->assertSame(18.0, (float) app(StockService::class)->quantity($store->id, $v->id));
    }

    public function test_sales_pages_and_permissions(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        foreach (['admin.pos.sales.index', 'admin.pos.returns.index', 'admin.pos.shifts.index', 'admin.pos.sync-errors.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->actingAs($this->userWithRole('editor'), 'web');
        $this->get(route('admin.pos.sales.index'))->assertForbidden();
        $this->get(route('admin.stores.index'))->assertForbidden();
        $this->get(route('admin.catalog.products.index'))->assertForbidden();
        $this->assertFalse(Register::query()->exists());
    }
}
