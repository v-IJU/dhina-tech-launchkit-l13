<?php

namespace App\Modules\Pos\Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Models\Barcode;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Inventory\Support\StockService;
use App\Modules\Pos\Support\PosPin;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the POS: Indian GST slabs, categories, products with HSN codes,
 * variants, barcodes, a demo store with one till, and opening stock.
 *
 * Run with:
 * php artisan db:seed --class="App\Modules\Pos\Database\Seeders\PosDemoSeeder"
 *
 * Safe to run more than once: it skips anything that already exists (matched by
 * GST rate, category name, SKU and store code).
 *
 * GST rates follow the slabs in force from 22 Sept 2025 (0%, 5%, 18%, 40%).
 * They are demo values: have the shop's accountant confirm the HSN code and
 * rate of every real product before going live.
 */
class PosDemoSeeder extends Seeder
{
    /** Demo store. Change the state code to the shop's GST state (33 = Tamil Nadu, 07 = Delhi, 29 = Karnataka, 27 = Maharashtra). */
    private const STORE = [
        'code' => 'MAIN',
        'name' => 'Main Store',
        'address' => '12, Market Road',
        'phone' => '+91 98765 43210',
        'gstin' => null,
        'state_code' => '33',
        'receipt_header' => 'Thank you for shopping with us',
        'receipt_footer' => 'Goods once sold can be exchanged within 7 days with bill.',
    ];

    /** Demo PIN for the first admin user. Only set outside production, and only if they have no PIN yet. */
    private const DEMO_PIN = '1234';

    private const RATES = [
        0 => 'GST 0% (Nil)',
        5 => 'GST 5%',
        18 => 'GST 18%',
        40 => 'GST 40%',
    ];

    private const CATEGORIES = [
        'Groceries & Staples' => '#16a34a',
        'Dairy' => '#0ea5e9',
        'Snacks & Beverages' => '#f59e0b',
        'Personal Care' => '#ec4899',
        'Household' => '#8b5cf6',
        'Stationery' => '#64748b',
        'Apparel & Footwear' => '#2563eb',
        'Electronics' => '#dc2626',
    ];

    /**
     * [category, product, HSN, GST %, unit, sold by weight, variants]
     * variant: [variant name, SKU, price ₹, MRP ₹, cost ₹, opening stock]
     * Prices include GST, as printed MRPs do in India.
     */
    private function products(): array
    {
        return [
            // Groceries & Staples
            ['Groceries & Staples', 'Sona Masoori Rice (loose)', '1006', 0, 'kg', true, [
                ['', 'RICE-SONA-LOOSE', 62, null, 52, 150],
            ]],
            ['Groceries & Staples', 'Basmati Rice (packed)', '1006', 5, 'pcs', false, [
                ['1 kg', 'RICE-BAS-1KG', 145, 160, 118, 40],
                ['5 kg', 'RICE-BAS-5KG', 680, 750, 560, 15],
            ]],
            ['Groceries & Staples', 'Whole Wheat Atta', '1101', 5, 'pcs', false, [
                ['5 kg', 'ATTA-5KG', 265, 290, 228, 30],
                ['10 kg', 'ATTA-10KG', 510, 560, 440, 12],
            ]],
            ['Groceries & Staples', 'Toor Dal (packed)', '0713', 5, 'pcs', false, [
                ['500 g', 'DAL-TOOR-500G', 89, 99, 74, 40],
                ['1 kg', 'DAL-TOOR-1KG', 172, 190, 145, 25],
            ]],
            ['Groceries & Staples', 'Sugar', '1701', 5, 'kg', true, [
                ['', 'SUGAR-LOOSE', 46, null, 40, 100],
            ]],
            ['Groceries & Staples', 'Sunflower Oil', '1512', 5, 'pcs', false, [
                ['1 L pouch', 'OIL-SUN-1L', 155, 175, 135, 36],
                ['5 L can', 'OIL-SUN-5L', 740, 820, 650, 8],
            ]],

            // Dairy
            ['Dairy', 'Toned Milk', '0401', 0, 'pcs', false, [
                ['500 ml', 'MILK-TONED-500', 27, 27, 24, 60],
                ['1 L', 'MILK-TONED-1L', 54, 54, 48, 40],
            ]],
            ['Dairy', 'Paneer', '0406', 0, 'pcs', false, [
                ['200 g', 'PANEER-200G', 90, 95, 76, 20],
            ]],
            ['Dairy', 'Butter', '0405', 5, 'pcs', false, [
                ['100 g', 'BUTTER-100G', 58, 60, 50, 30],
                ['500 g', 'BUTTER-500G', 275, 285, 240, 10],
            ]],
            ['Dairy', 'Cow Ghee', '0405', 5, 'pcs', false, [
                ['500 ml', 'GHEE-500ML', 330, 360, 290, 18],
                ['1 L', 'GHEE-1L', 640, 699, 560, 10],
            ]],

            // Snacks & Beverages
            ['Snacks & Beverages', 'Cream Biscuits', '1905', 5, 'pcs', false, [
                ['Chocolate', 'BISC-CRM-CHOC', 30, 30, 25, 60],
                ['Vanilla', 'BISC-CRM-VAN', 30, 30, 25, 60],
            ]],
            ['Snacks & Beverages', 'Mixture Namkeen', '2106', 5, 'pcs', false, [
                ['200 g', 'NAMK-MIX-200G', 55, 60, 45, 40],
            ]],
            ['Snacks & Beverages', 'Milk Chocolate Bar', '1806', 5, 'pcs', false, [
                ['50 g', 'CHOC-MILK-50G', 50, 50, 41, 50],
            ]],
            ['Snacks & Beverages', 'Assam Tea', '0902', 5, 'pcs', false, [
                ['250 g', 'TEA-ASSAM-250G', 140, 155, 118, 30],
            ]],
            ['Snacks & Beverages', 'Instant Coffee', '2101', 5, 'pcs', false, [
                ['50 g jar', 'COFFEE-50G', 175, 190, 148, 24],
            ]],
            ['Snacks & Beverages', 'Packaged Drinking Water', '2201', 5, 'pcs', false, [
                ['1 L', 'WATER-1L', 20, 20, 14, 120],
            ]],
            ['Snacks & Beverages', 'Cola Soft Drink', '2202', 40, 'pcs', false, [
                ['750 ml', 'COLA-750ML', 45, 45, 36, 48],
            ]],

            // Personal Care
            ['Personal Care', 'Bath Soap', '3401', 5, 'pcs', false, [
                ['Pack of 4', 'SOAP-4PK', 160, 180, 132, 30],
            ]],
            ['Personal Care', 'Shampoo', '3305', 5, 'pcs', false, [
                ['180 ml', 'SHAMPOO-180', 155, 170, 128, 24],
            ]],
            ['Personal Care', 'Toothpaste', '3306', 5, 'pcs', false, [
                ['150 g', 'TPASTE-150G', 98, 110, 80, 36],
            ]],

            // Household
            ['Household', 'Detergent Powder', '3402', 18, 'pcs', false, [
                ['1 kg', 'DETERG-1KG', 135, 150, 108, 30],
            ]],
            ['Household', 'Floor Cleaner', '3402', 18, 'pcs', false, [
                ['1 L', 'FLOORCL-1L', 199, 225, 158, 20],
            ]],
            ['Household', 'Steel Water Bottle', '7323', 5, 'pcs', false, [
                ['1 L', 'BOTTLE-STL-1L', 349, 399, 260, 15],
            ]],

            // Stationery
            ['Stationery', 'Ruled Notebook', '4820', 0, 'pcs', false, [
                ['172 pages', 'NOTEBK-172', 60, 65, 45, 80],
            ]],
            ['Stationery', 'HB Pencils', '9609', 0, 'pcs', false, [
                ['Pack of 10', 'PENCIL-HB-10', 50, 55, 36, 50],
            ]],

            // Apparel & Footwear: up to ₹2,500 per piece is 5%, above is 18%.
            ['Apparel & Footwear', 'Cotton T-Shirt', '6109', 5, 'pcs', false, [
                ['Black / M', 'TSHIRT-BLK-M', 499, 599, 280, 12],
                ['Black / L', 'TSHIRT-BLK-L', 499, 599, 280, 12],
                ['White / M', 'TSHIRT-WHT-M', 499, 599, 280, 10],
                ['White / L', 'TSHIRT-WHT-L', 499, 599, 280, 10],
            ]],
            ['Apparel & Footwear', 'Premium Denim Jeans', '6203', 18, 'pcs', false, [
                ['32', 'JEANS-PRM-32', 2999, 3499, 1800, 6],
                ['34', 'JEANS-PRM-34', 2999, 3499, 1800, 6],
            ]],
            ['Apparel & Footwear', 'Rubber Slippers', '6402', 5, 'pcs', false, [
                ['Size 8', 'SLIPPER-8', 249, 299, 150, 10],
                ['Size 9', 'SLIPPER-9', 249, 299, 150, 10],
            ]],

            // Electronics
            ['Electronics', 'LED Bulb 9W', '8539', 18, 'pcs', false, [
                ['Cool white', 'LED-9W-CW', 99, 120, 62, 40],
            ]],
            ['Electronics', 'USB-C Charger 20W', '8504', 18, 'pcs', false, [
                ['', 'CHARGER-20W', 799, 999, 520, 10],
            ]],
            ['Electronics', 'Wired Earphones', '8518', 18, 'pcs', false, [
                ['', 'EARPHONE-WIRED', 399, 499, 240, 15],
            ]],
        ];
    }

    public function run(StockService $stock): void
    {
        DB::transaction(function () use ($stock) {
            $rates = $this->seedRates();
            $categories = $this->seedCategories();
            $store = $this->seedStore();

            $made = 0;
            foreach ($this->products() as $i => [$category, $name, $hsn, $gst, $unit, $byWeight, $variants]) {
                $product = Product::firstOrCreate(
                    ['name' => $name, 'category_id' => $categories[$category]],
                    ['hsn_code' => $hsn, 'tax_rate_id' => $rates[$gst], 'unit' => $unit, 'sold_by_weight' => $byWeight, 'track_stock' => true, 'is_active' => true],
                );

                foreach ($variants as $j => [$variantName, $sku, $price, $mrp, $cost, $opening]) {
                    if (Variant::withTrashed()->where('sku', $sku)->exists()) {
                        continue;
                    }

                    $variant = Variant::create([
                        'product_id' => $product->id,
                        'sku' => $sku,
                        'name' => $variantName,
                        'price' => $price * 100,
                        'mrp' => $mrp !== null ? $mrp * 100 : null,
                        'cost' => $cost * 100,
                        'prices_include_tax' => true,
                        'is_active' => true,
                    ]);

                    // In-store barcode (EAN-13, prefix 200 is reserved for shop use, so it never clashes with real products).
                    $barcode = $this->ean13('200'.str_pad((string) ($i * 10 + $j + 1), 9, '0', STR_PAD_LEFT));
                    if (! Barcode::withTrashed()->where('barcode', $barcode)->exists()) {
                        Barcode::create(['variant_id' => $variant->id, 'barcode' => $barcode]);
                    }

                    $stock->move($store->id, $variant->id, (string) $opening, 'opening', ['note' => 'Demo opening stock']);
                    DB::table('stock_levels')->where(['store_id' => $store->id, 'variant_id' => $variant->id])
                        ->update(['low_stock_at' => max(1, (int) floor($opening / 5))]);
                    $made++;
                }
            }

            $this->command?->info("POS demo: {$made} new variants with opening stock in store {$store->code}.");
        });
    }

    /** @return array<int, int> GST percent => tax rate id */
    private function seedRates(): array
    {
        $ids = [];
        foreach (self::RATES as $percent => $name) {
            $rate = TaxRate::firstOrCreate(['rate_bp' => $percent * 100, 'cess_bp' => 0], ['name' => $name, 'is_active' => true]);
            $ids[$percent] = $rate->id;
        }

        return $ids;
    }

    /** @return array<string, int> category name => id */
    private function seedCategories(): array
    {
        $ids = [];
        $order = 0;
        foreach (self::CATEGORIES as $name => $color) {
            $ids[$name] = Category::firstOrCreate(['name' => $name, 'parent_id' => null], ['color' => $color, 'sort_order' => ++$order * 10, 'is_active' => true])->id;
        }

        return $ids;
    }

    private function seedStore(): Store
    {
        $store = Store::firstOrCreate(['code' => self::STORE['code']], self::STORE + ['allow_negative_stock' => true, 'max_offline_hours' => 72, 'is_active' => true]);

        if (! $store->registers()->exists()) {
            $store->registers()->create(['code' => 'T1', 'name' => 'Front counter']);
        }

        $admin = User::role('super-admin')->orderBy('id')->first() ?? User::query()->orderBy('id')->first();
        if ($admin) {
            $store->users()->syncWithoutDetaching([$admin->id]);
            if (! app()->environment('production') && $admin->pos_pin_hash === null) {
                PosPin::set($admin, self::DEMO_PIN);
                $this->command?->warn("Demo till PIN for {$admin->email} is ".self::DEMO_PIN.'. Change it in Stores → Edit.');
            }
        }

        return $store;
    }

    /** Adds the EAN-13 check digit to a 12-digit code. */
    private function ean13(string $twelve): string
    {
        $sum = 0;
        foreach (str_split($twelve) as $k => $digit) {
            $sum += (int) $digit * ($k % 2 === 0 ? 1 : 3);
        }

        return $twelve.((10 - $sum % 10) % 10);
    }
}
