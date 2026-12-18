<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

/**
 * GST per line, in paise. The till runs the same rules in JavaScript (Resources/till/gst.js);
 * the server uses this to check what the till sent, never to change it.
 *
 *  - Tax-inclusive price (most Indian retail): taxable = amount × 10000 / (10000 + rate + cess).
 *  - Same state (or no customer GSTIN from another state): half CGST, half SGST. Otherwise IGST.
 */
final class Gst
{
    /**
     * @return array{taxable_value: int, cgst: int, sgst: int, igst: int, cess: int, line_total: int}
     */
    public static function line(int $amount, int $rateBp, int $cessBp, bool $inclusive, bool $interState): array
    {
        if ($inclusive) {
            $taxable = (int) round($amount * 10000 / (10000 + $rateBp + $cessBp));
            $total = $amount;
        } else {
            $taxable = $amount;
            $total = $amount + (int) round($amount * $rateBp / 10000) + (int) round($amount * $cessBp / 10000);
        }
        $cess = (int) round($taxable * $cessBp / 10000);
        $tax = $total - $taxable - $cess;

        if ($interState) {
            return ['taxable_value' => $taxable, 'cgst' => 0, 'sgst' => 0, 'igst' => $tax, 'cess' => $cess, 'line_total' => $total];
        }
        $cgst = intdiv($tax, 2);

        return ['taxable_value' => $taxable, 'cgst' => $cgst, 'sgst' => $tax - $cgst, 'igst' => 0, 'cess' => $cess, 'line_total' => $total];
    }

    /** Is the customer's GSTIN from another state than the store? (The first two digits are the state code.) */
    public static function interState(?string $storeState, ?string $customerGstin): bool
    {
        if (! $storeState || ! $customerGstin || strlen($customerGstin) < 2) {
            return false;
        }

        return substr($customerGstin, 0, 2) !== str_pad($storeState, 2, '0', STR_PAD_LEFT);
    }
}
