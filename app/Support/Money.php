<?php

namespace App\Support;

use App\Models\User;

/**
 * USD amounts are stored as integer cents everywhere.
 */
class Money
{
    /**
     * Parse what the manager typed into cents. Accepts Arabic/Persian digits,
     * a decimal comma or the Arabic decimal separator, and an optional "$".
     * Returns null when it is not a valid amount with at most 2 decimals.
     */
    public static function parse(string $input): ?int
    {
        $value = str_replace(['٫', ','], '.', User::toLatinDigits($input));
        $value = preg_replace('/[\s$]+/u', '', $value) ?? '';

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $m) !== 1 || strlen(ltrim($m[1], '0')) > 12) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /**
     * 123456 -> "$1,234.56", -500 -> "-$5.00".
     */
    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.'$'.number_format(intdiv($cents, 100)).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Cents back into the form field: 1250 -> "12.50".
     */
    public static function toInput(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
