<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row per stock change. Never edited or deleted: a mistake is fixed with another movement. */
class StockMovement extends Model
{
    use HasUuids;

    public const REASONS = ['opening', 'sale', 'return', 'void', 'adjustment', 'damage', 'transfer_in', 'transfer_out', 'purchase'];

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['id', 'store_id', 'variant_id', 'qty_change', 'reason', 'source_type', 'source_id', 'user_id', 'register_id', 'note', 'occurred_at'];

    protected function casts(): array
    {
        return ['qty_change' => 'decimal:3', 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<Variant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class)->withTrashed();
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
