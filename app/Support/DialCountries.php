<?php

namespace App\Support;

use App\Models\User;

/**
 * Countries and their dial codes (config/dial_countries.php): for the phone country picker and for checking
 * how many digits a number has. Phones are stored as before (User::normalizePhone); the country is read back
 * from the number itself.
 */
final class DialCountries
{
    public const DEFAULT = 'LB';

    /**
     * For the picker, names in the current language. The same matching and lengths are used in
     * resources/js/phone.js, which sorts the list.
     *
     * @return list<array{iso: string, name: string, code: string, lengths: list<int>, trunk: string, area: string, main: bool}>
     */
    public static function all(): array
    {
        $names = (array) trans('dial-countries');
        $countries = [];

        foreach (config('dial_countries') as $iso => $country) {
            $countries[] = [
                'iso' => $iso,
                'name' => $names[$iso],
                'code' => $country['code'],
                'lengths' => self::storableLengths($country),
                'trunk' => $country['trunk'] ?? '',
                'area' => $country['area'] ?? '',
                'main' => $country['main'] ?? false,
            ];
        }

        return $countries;
    }

    /**
     * The country of a foreign number written as digits, country code first. Countries sharing a code are
     * told apart by their area code where there is one, else it is the main one (+1: United States).
     */
    public static function forNumber(string $digits): ?string
    {
        $main = null;

        foreach (config('dial_countries') as $iso => $country) {
            if (! str_starts_with($digits, $country['code'])) {
                continue;
            }

            if (isset($country['area']) && preg_match('/^(?:'.$country['area'].')/', substr($digits, strlen($country['code']))) === 1) {
                return $iso;
            }

            if ($country['main'] ?? false) {
                $main = $iso;
            }
        }

        return $main;
    }

    /**
     * What is wrong with a typed number's length for its country, or null if nothing is.
     * A number typed without + or 00 is Lebanese, as in User::normalizePhone().
     */
    public static function lengthError(string $typed): ?string
    {
        $foreign = User::foreignDigits($typed);

        if ($foreign === null) {
            $iso = self::DEFAULT;
            $national = preg_replace('/^0/', '', User::normalizePhone($typed)) ?? '';
        } else {
            $iso = self::forNumber($foreign);

            if ($iso === null) {
                return __('Enter a valid phone number.');
            }

            $national = substr($foreign, strlen(config("dial_countries.$iso.code")));
        }

        $country = config("dial_countries.$iso");
        $lengths = self::storableLengths($country);

        if ($lengths === []) {
            return __('Enter a valid phone number.');
        }

        if (in_array(strlen($national), $lengths, true)) {
            return null;
        }

        // Isolated, so that "+961" stays in that order inside an Arabic sentence.
        $code = "\u{2066}+{$country['code']}\u{2069}";
        $digits = self::describe($lengths);

        // A shared code (+1, +44...) cannot say which of its countries was meant.
        $shared = count(array_filter(config('dial_countries'), fn (array $other): bool => $other['code'] === $country['code'])) > 1;

        return $shared
            ? __('Numbers starting with :code need :digits digits after the code.', compact('code', 'digits'))
            : __(':country numbers need :digits digits after :code.', ['country' => __("dial-countries.$iso"), 'digits' => $digits, 'code' => $code]);
    }

    /**
     * The lengths that can be stored: a foreign number needs 9 to 15 digits with its code, or it would be
     * read as a Lebanese one (User::isForeignPhone).
     *
     * @param  array{code: string, lengths: list<int>}  $country
     * @return list<int>
     */
    private static function storableLengths(array $country): array
    {
        if ($country['code'] === '961') {
            return $country['lengths'];
        }

        return array_values(array_filter($country['lengths'], function (int $length) use ($country): bool {
            $total = $length + strlen($country['code']);

            return $total >= 9 && $total <= 15;
        }));
    }

    /**
     * "9", "7 or 8", "5 to 12".
     *
     * @param  non-empty-list<int>  $lengths
     */
    private static function describe(array $lengths): string
    {
        $min = min($lengths);
        $max = max($lengths);

        return match (true) {
            $min === $max => (string) $min,
            count($lengths) === 2 => __(':min or :max', compact('min', 'max')),
            default => __(':min to :max', compact('min', 'max')),
        };
    }
}
