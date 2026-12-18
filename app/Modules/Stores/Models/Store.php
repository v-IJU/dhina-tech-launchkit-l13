<?php

declare(strict_types=1);

namespace App\Modules\Stores\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A shop location. Staff are linked through store_user: only they can sign in to its tills.
 */
class Store extends Model
{
    use LogsActivity, SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $attributes = ['is_active' => true, 'allow_negative_stock' => true, 'max_offline_hours' => 72, 'timezone' => 'Asia/Kolkata'];

    protected $fillable = ['code', 'name', 'address', 'phone', 'gstin', 'state_code', 'timezone', 'receipt_header', 'receipt_footer', 'allow_negative_stock', 'max_offline_hours', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'allow_negative_stock' => 'boolean', 'max_offline_hours' => 'integer'];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user');
    }

    /** @return HasMany<Register, $this> */
    public function registers(): HasMany
    {
        return $this->hasMany(Register::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
