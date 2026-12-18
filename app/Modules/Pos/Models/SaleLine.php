<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Catalog\Models\Variant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Name, SKU, HSN, price and tax rate are copied at the moment of sale. */
class SaleLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'pos_sale_lines';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'returned_qty' => 'decimal:3'] + array_fill_keys(
            ['unit_price', 'list_price', 'discount', 'tax_rate_bp', 'cess_bp', 'taxable_value', 'cgst', 'sgst', 'igst', 'cess', 'line_total'], 'integer');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Variant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class)->withTrashed();
    }
}
