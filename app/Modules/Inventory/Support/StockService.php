<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only way stock changes: write a movement and move the running total in the same transaction.
 * Call it inside your own DB::transaction() when the stock change belongs to a bigger save (a sale).
 */
final class StockService
{
    /**
     * @param  array{id?: string, source_type?: ?string, source_id?: ?string, user_id?: ?int, register_id?: ?int, note?: ?string, occurred_at?: mixed}  $meta
     */
    public function move(int $storeId, int $variantId, string $qtyChange, string $reason, array $meta = []): StockMovement
    {
        if (! in_array($reason, StockMovement::REASONS, true)) {
            throw new \InvalidArgumentException("Unknown stock reason: {$reason}");
        }

        return DB::transaction(function () use ($storeId, $variantId, $qtyChange, $reason, $meta) {
            $movement = StockMovement::create([
                'id' => $meta['id'] ?? (string) Str::uuid(),
                'store_id' => $storeId,
                'variant_id' => $variantId,
                'qty_change' => $qtyChange,
                'reason' => $reason,
                'source_type' => $meta['source_type'] ?? null,
                'source_id' => $meta['source_id'] ?? null,
                'user_id' => $meta['user_id'] ?? null,
                'register_id' => $meta['register_id'] ?? null,
                'note' => $meta['note'] ?? null,
                'occurred_at' => $meta['occurred_at'] ?? now(),
            ]);

            $now = now()->format('Y-m-d H:i:s.v');
            $exists = DB::table('stock_levels')->where(['store_id' => $storeId, 'variant_id' => $variantId])->lockForUpdate()->exists();
            if ($exists) {
                DB::table('stock_levels')->where(['store_id' => $storeId, 'variant_id' => $variantId])
                    ->update(['quantity' => DB::raw('quantity + ('.(float) $qtyChange.')'), 'updated_at' => $now]);
            } else {
                DB::table('stock_levels')->insert(['store_id' => $storeId, 'variant_id' => $variantId, 'quantity' => $qtyChange, 'updated_at' => $now]);
            }

            return $movement;
        });
    }

    public function quantity(int $storeId, int $variantId): string
    {
        return (string) (DB::table('stock_levels')->where(['store_id' => $storeId, 'variant_id' => $variantId])->value('quantity') ?? '0');
    }

    /** Recalculate every running total from the ledger. Returns how many levels were rewritten. */
    public function rebuild(): int
    {
        return DB::transaction(function () {
            $now = now()->format('Y-m-d H:i:s.v');
            $sums = DB::table('stock_movements')->selectRaw('store_id, variant_id, SUM(qty_change) as qty')->groupBy('store_id', 'variant_id')->get();
            DB::table('stock_levels')->update(['quantity' => 0, 'updated_at' => $now]);
            foreach ($sums as $row) {
                DB::table('stock_levels')->updateOrInsert(
                    ['store_id' => $row->store_id, 'variant_id' => $row->variant_id],
                    ['quantity' => $row->qty, 'updated_at' => $now],
                );
            }

            return $sums->count();
        });
    }
}
