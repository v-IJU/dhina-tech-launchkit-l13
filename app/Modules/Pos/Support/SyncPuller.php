<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Models\User;
use App\Modules\Stores\Models\Register;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything a till keeps locally, sent as "rows changed since the till's cursor" per table.
 *
 * Rules (POS design doc, "Pull rules"):
 *  - cursor per table = highest updated_at the till has seen;
 *  - rows with updated_at >= cursor - 5 s are returned (catches rows saved in the same instant;
 *    the till just writes them again);
 *  - soft-deleted rows are included, with deleted_at, so the till removes them;
 *  - at most PAGE rows per table per call; has_more = true means "call again with the new cursors".
 * Cost prices, other stores' data and passwords are never sent.
 */
final class SyncPuller
{
    public const PAGE = 1000;

    private const OVERLAP_SECONDS = 5;

    /**
     * @param  array<string, string|null>  $cursors
     * @return array<string, mixed>
     */
    public function pull(Register $register, array $cursors): array
    {
        $storeId = $register->store_id;
        $data = [];
        $next = [];
        $hasMore = false;

        $tables = [
            'categories' => fn () => DB::table('catalog_categories')->select('id', 'parent_id', 'name', 'sort_order', 'color', 'is_active', 'updated_at', 'deleted_at'),
            'tax_rates' => fn () => DB::table('catalog_tax_rates')->select('id', 'name', 'rate_bp', 'cess_bp', 'is_active', 'updated_at', 'deleted_at'),
            'products' => fn () => DB::table('catalog_products')->select('id', 'category_id', 'name', 'hsn_code', 'tax_rate_id', 'unit', 'sold_by_weight', 'track_stock', 'image_path', 'is_active', 'updated_at', 'deleted_at'),
            'variants' => fn () => DB::table('catalog_variants')->select('id', 'product_id', 'sku', 'name', 'price', 'mrp', 'prices_include_tax', 'tax_rate_id', 'is_active', 'updated_at', 'deleted_at'),
            'barcodes' => fn () => DB::table('catalog_barcodes')->select('id', 'variant_id', 'barcode', 'updated_at', 'deleted_at'),
            'store_prices' => fn () => DB::table('catalog_store_prices')->where('store_id', $storeId)->select('variant_id', 'price', 'updated_at'),
            'stock' => fn () => DB::table('stock_levels')->where('store_id', $storeId)->select('variant_id', 'quantity', 'low_stock_at', 'updated_at'),
            'customers' => fn () => DB::table('customers')->where('status', 'active')->select('id', 'name', 'email', 'phone', 'updated_at'),
        ];

        foreach ($tables as $name => $query) {
            $since = isset($cursors[$name]) && $cursors[$name] !== '' ? Carbon::parse($cursors[$name])->subSeconds(self::OVERLAP_SECONDS) : null;
            $rows = $query()
                ->when($since, fn ($q) => $q->where('updated_at', '>=', $since->format('Y-m-d H:i:s.v')))
                ->when($name === 'customers' && ! $since, fn ($q) => $q->orderByDesc('updated_at')->limit(5000))
                ->when($name !== 'customers' || $since, fn ($q) => $q->orderBy('updated_at')->limit(self::PAGE))
                ->get();

            if ($name === 'customers' && ! $since) {
                $rows = $rows->sortBy('updated_at')->values(); // first sync: the 5,000 most recent customers
            } elseif ($rows->count() >= self::PAGE) {
                $hasMore = true;
            }

            $data[$name] = $rows;
            $next[$name] = $rows->isNotEmpty() ? (string) $rows->last()->updated_at : ($cursors[$name] ?? null);
        }

        return [
            'server_time' => now()->toIso8601String(),
            'cursors' => $next,
            'has_more' => $hasMore,
            'data' => $data + ['staff' => $this->staff($register)],
            // Store settings (receipt text, negative stock, offline limit) can change after the till was set up.
            'store' => $this->storeSettings($register),
        ];
    }

    /**
     * Staff allowed to sell at this store, with their PIN hash (the till checks PINs offline).
     * Always the full list: it is small, and a removal from the store must reach the till.
     *
     * @return list<array<string, mixed>>
     */
    public function staff(Register $register): array
    {
        return User::query()
            ->whereIn('id', DB::table('store_user')->where('store_id', $register->store_id)->pluck('user_id'))
            ->where('status', 'active')
            ->whereNotNull('pos_pin_hash')
            ->get()
            ->filter(fn (User $u) => $u->can('pos.sell'))
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'pin_hash' => $u->pos_pin_hash,
                'pin_salt' => $u->pos_pin_salt,
                'permissions' => collect(['pos.oversell', 'pos.discount', 'pos.price_override', 'pos.refund', 'pos.void', 'pos.shift.close'])
                    ->filter(fn ($p) => $u->can($p))->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * What the till needs on first start, besides a full pull: its store, its own identity and
     * where its invoice numbering stands (a replaced device carries on without gaps or repeats).
     *
     * @return array<string, mixed>
     */
    /** @return array<string, mixed> */
    public function storeSettings(Register $register): array
    {
        return $register->store()->firstOrFail()->only([ // fresh: a store edit must reach the till on its next pull
            'id', 'code', 'name', 'address', 'phone', 'gstin', 'state_code', 'timezone', 'receipt_header', 'receipt_footer', 'allow_negative_stock', 'max_offline_hours']);
    }

    public function settings(Register $register): array
    {
        $store = $register->store;
        $sale = $register->seriesFor('sale');
        $credit = $register->seriesFor('credit_note');

        return [
            'register' => ['id' => $register->id, 'code' => $register->code, 'name' => $register->name],
            'store' => $this->storeSettings($register),
            'series' => [
                'sale' => ['financial_year' => $sale->financial_year, 'prefix' => $sale->prefix, 'last_number' => $sale->last_number],
                'credit_note' => ['financial_year' => $credit->financial_year, 'prefix' => $credit->prefix, 'last_number' => $credit->last_number],
            ],
            'pin_rounds' => PosPin::ROUNDS,
        ];
    }
}
