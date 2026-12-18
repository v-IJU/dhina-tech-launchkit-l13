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

/** A return / refund against an earlier sale, printed as a credit note. */
class SaleReturn extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'pos_returns';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['returned_at' => 'datetime', 'synced_at' => 'datetime'] + array_fill_keys(['taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'cess_total', 'total'], 'integer');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'original_sale_id');
    }

    /** @return HasMany<ReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ReturnLine::class, 'return_id');
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return BelongsTo<Register, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
