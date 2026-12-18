<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * What the customer recognises ("Cotton shirt"). Every product has at least one variant:
 * sale lines, barcodes and stock always point at a variant.
 */
class Product extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'catalog_products';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $attributes = ['is_active' => true, 'track_stock' => true, 'sold_by_weight' => false, 'unit' => 'pcs'];

    protected $fillable = ['category_id', 'name', 'hsn_code', 'tax_rate_id', 'unit', 'sold_by_weight', 'track_stock', 'image_path', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'track_stock' => 'boolean', 'sold_by_weight' => 'boolean'];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<TaxRate, $this> */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    /** @return HasMany<Variant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('catalog')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
