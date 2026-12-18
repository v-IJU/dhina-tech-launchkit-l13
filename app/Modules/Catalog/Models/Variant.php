<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** What is scanned, priced and stocked ("Cotton shirt, Blue / M"). Prices are paise. */
class Variant extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'catalog_variants';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $attributes = ['is_active' => true, 'prices_include_tax' => true, 'name' => ''];

    protected $fillable = ['product_id', 'sku', 'name', 'price', 'mrp', 'cost', 'prices_include_tax', 'tax_rate_id', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'mrp' => 'integer', 'cost' => 'integer', 'prices_include_tax' => 'boolean', 'is_active' => 'boolean'];
    }

    /** Every price change is kept with its time, so old-price sales from offline tills can be found later. */
    protected static function booted(): void
    {
        static::created(fn (Variant $v) => $v->recordPrice(null));
        static::updated(function (Variant $v) {
            if ($v->wasChanged('price')) {
                $v->recordPrice((int) $v->getOriginal('price'));
            }
        });
    }

    private function recordPrice(?int $previous): void
    {
        DB::table('catalog_price_history')->insert([
            'variant_id' => $this->id,
            'price' => $this->price,
            'previous_price' => $previous,
            'user_id' => Auth::id(),
            'changed_at' => now()->utc()->format('Y-m-d H:i:s.v'), // UTC, like pos_sales.sold_at
        ]);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<TaxRate, $this> */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    /** @return HasMany<Barcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(Barcode::class);
    }

    /** Product name + option text, e.g. "Cotton shirt · Blue / M". */
    public function fullName(): string
    {
        $base = (string) $this->product?->name;

        return $this->name !== '' ? $base.' · '.$this->name : $base;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('catalog')->logOnly(['sku', 'name', 'price', 'mrp', 'cost', 'tax_rate_id', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
