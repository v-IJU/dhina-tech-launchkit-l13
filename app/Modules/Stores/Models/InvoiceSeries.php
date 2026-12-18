<?php

declare(strict_types=1);

namespace App\Modules\Stores\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceSeries extends Model
{
    protected $table = 'pos_invoice_series';

    protected $fillable = ['register_id', 'kind', 'financial_year', 'prefix', 'last_number'];

    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }

    /** Highest number seen in an invoice like "DEL1-T1-2627-000123" → 123. */
    public static function numberFrom(string $invoiceNo): int
    {
        return preg_match('/(\d+)$/', $invoiceNo, $m) ? (int) $m[1] : 0;
    }
}
