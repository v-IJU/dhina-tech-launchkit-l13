<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Models\User;
use App\Modules\Stores\Models\Register;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A cashier session on one till: opening float, sales, closing cash count. Made on the till. */
class Shift extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'pos_shifts';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'synced_at' => 'datetime', 'opening_float' => 'integer', 'expected_cash' => 'integer', 'counted_cash' => 'integer', 'difference' => 'integer'];
    }

    /** @return BelongsTo<Register, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'shift_id');
    }
}
