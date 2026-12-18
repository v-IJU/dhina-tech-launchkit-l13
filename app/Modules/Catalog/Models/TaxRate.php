<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** GST rate in basis points: 18% = 1800. Old rates stay for old invoices. */
class TaxRate extends Model
{
    use SoftDeletes;

    protected $table = 'catalog_tax_rates';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $attributes = ['is_active' => true, 'cess_bp' => 0];

    protected $fillable = ['name', 'rate_bp', 'cess_bp', 'is_active'];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'cess_bp' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function percent(): string
    {
        return rtrim(rtrim(number_format($this->rate_bp / 100, 2), '0'), '.').'%';
    }
}
