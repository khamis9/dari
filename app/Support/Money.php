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
     * a decimal comma or the Arabic decimal separator, thousands separators ("1,500", "1,500.50") and an
     * optional "$". Amounts have at most 2 decimals, so a comma before exactly 3 digits is never a decimal one.
     * Returns null when it is not a valid amount.
     */
    public static function parse(string $input): ?int
    {
        $value = preg_replace('/[\s$]+/u', '', User::toLatinDigits($input)) ?? '';

        // Whole groups of 3 digits only: "1,50" is 1.50, and "1,5000" or "1,500,00" is not an amount.
        if (preg_match('/^[1-9]\d{0,2}(?:[,٬]\d{3})+(?:[.٫]\d{1,2})?$/u', $value) === 1) {
            $value = str_replace([',', '٬'], '', $value);
        }

        $value = str_replace(['٫', ','], '.', $value);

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
     * Short form for chips and tiles: whole dollars drop the cents. 74000 -> "$740", 74050 -> "$740.50".
     */
    public static function compact(int $cents): string
    {
        $formatted = self::format($cents);

        return str_ends_with($formatted, '.00') ? substr($formatted, 0, -3) : $formatted;
    }

    /**
     * "$1,240" and ".50" separately, for big amounts whose cents are set smaller. Always positive.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(int $cents): array
    {
        $cents = abs($cents);

        return ['$'.number_format(intdiv($cents, 100)), '.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT)];
    }

    /**
     * Cents back into the form field: 1250 -> "12.50".
     */
    public static function toInput(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
