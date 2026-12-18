<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

/**
 * Money is stored as whole paise (BIGINT). These helpers convert at the edges only:
 * forms take rupees ("123.45"), the database and the till work in paise (12345).
 */
final class Money
{
    public static function toPaise(string|int|float|null $rupees): ?int
    {
        if ($rupees === null || $rupees === '') {
            return null;
        }

        return (int) round(((float) str_replace(',', '', (string) $rupees)) * 100);
    }

    public static function toRupees(?int $paise): string
    {
        return $paise === null ? '' : number_format($paise / 100, 2, '.', '');
    }

    public static function format(?int $paise): string
    {
        if ($paise === null) {
            return '—';
        }
        $sign = $paise < 0 ? '-' : '';

        return $sign.'₹'.self::indian(abs($paise) / 100);
    }

    /** 1234567.5 → "12,34,567.50" (Indian grouping). */
    private static function indian(float $amount): string
    {
        [$int, $dec] = explode('.', number_format($amount, 2, '.', ''));
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        if ($rest !== '') {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $last3 = $rest.','.$last3;
        }

        return $last3.'.'.$dec;
    }
}
