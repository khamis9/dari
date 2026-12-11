<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * A USD amount in words, for receipt vouchers, in English and in Arabic.
 * Written here rather than with ICU's spellout so the words are the same on every server.
 *
 * English: "One thousand two hundred and thirty-four US dollars and fifty-six cents".
 * Arabic: "فقط ألف ومئتان وأربعة وثلاثون دولاراً أميركياً وستة وخمسون سنتاً لا غير", with the counted
 * noun in the form Arabic requires after each number (دولار، دولاران، دولارات، دولاراً).
 */
final class AmountInWords
{
    private const MAX_DOLLARS = 999_999_999_999;

    private const EN_ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
        'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const EN_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    private const EN_SCALES = ['', 'thousand', 'million', 'billion'];

    private const AR_ONES = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة'];

    private const AR_TEENS = [11 => 'أحد عشر', 12 => 'اثنا عشر'];

    private const AR_TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const AR_HUNDREDS = ['', 'مئة', 'مئتان', 'ثلاثمئة', 'أربعمئة', 'خمسمئة', 'ستمئة', 'سبعمئة', 'ثمانمئة', 'تسعمئة'];

    /**
     * Scale nouns: [one, two, 3-10 (plural), 11-99 (accusative), 100+ (genitive singular)].
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    private const AR_SCALES = [
        1 => ['ألف', 'ألفان', 'آلاف', 'ألفاً', 'ألف'],
        2 => ['مليون', 'مليونان', 'ملايين', 'مليوناً', 'مليون'],
        3 => ['مليار', 'ملياران', 'مليارات', 'ملياراً', 'مليار'],
    ];

    public static function english(int $cents): string
    {
        [$dollars, $rest] = self::parts($cents);

        $parts = [];
        if ($dollars > 0 || $rest === 0) {
            $parts[] = ($dollars === 0 ? 'zero' : self::englishNumber($dollars)).' '.($dollars === 1 ? 'US dollar' : 'US dollars');
        }
        if ($rest > 0) {
            $parts[] = self::englishNumber($rest).' '.($rest === 1 ? 'cent' : 'cents');
        }

        return ucfirst(implode(' and ', $parts));
    }

    public static function arabic(int $cents): string
    {
        [$dollars, $rest] = self::parts($cents);

        $parts = [];
        if ($dollars > 0 || $rest === 0) {
            $parts[] = $dollars === 0 ? 'صفر دولار أميركي' : self::arabicCounted($dollars, [
                'دولار أميركي واحد', 'دولاران أميركيان', 'دولارات أميركية', 'دولاراً أميركياً', 'دولار أميركي',
            ]);
        }
        if ($rest > 0) {
            $parts[] = self::arabicCounted($rest, ['سنت واحد', 'سنتان', 'سنتات', 'سنتاً', 'سنت']);
        }

        return 'فقط '.implode(' و', $parts).' لا غير';
    }

    /**
     * @return array{0: int, 1: int} whole dollars and the cents left
     */
    private static function parts(int $cents): array
    {
        if ($cents < 0 || intdiv($cents, 100) > self::MAX_DOLLARS) {
            throw new InvalidArgumentException("Cannot write {$cents} cents in words.");
        }

        return [intdiv($cents, 100), $cents % 100];
    }

    /** 1234 -> "one thousand two hundred and thirty-four" (British, as on Lebanese receipts). */
    private static function englishNumber(int $n): string
    {
        $groups = [];
        for ($scale = 0; $n > 0; $scale++, $n = intdiv($n, 1000)) {
            $groups[$scale] = $n % 1000;
        }

        $words = [];
        foreach (array_reverse($groups, true) as $scale => $group) {
            if ($group === 0) {
                continue;
            }

            $text = self::englishBelowThousand($group);
            // "one thousand and five": "and" before a last group under 100 that follows a larger one.
            if ($scale === 0 && $group < 100 && $words !== []) {
                $text = 'and '.$text;
            }
            $words[] = trim($text.' '.self::EN_SCALES[$scale]);
        }

        return implode(' ', $words);
    }

    private static function englishBelowThousand(int $n): string
    {
        $hundreds = intdiv($n, 100);
        $rest = $n % 100;

        $words = $hundreds > 0 ? self::EN_ONES[$hundreds].' hundred' : '';

        if ($rest > 0) {
            $tens = $rest < 20 ? self::EN_ONES[$rest] : self::EN_TENS[intdiv($rest, 10)].($rest % 10 > 0 ? '-'.self::EN_ONES[$rest % 10] : '');
            $words = $words === '' ? $tens : $words.' and '.$tens;
        }

        return $words;
    }

    /**
     * A number with its counted noun in the right form.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string}  $noun  [one, two, 3-10, 11-99, 100+ and round]
     */
    private static function arabicCounted(int $n, array $noun): string
    {
        if ($n === 1) {
            return $noun[0];
        }
        if ($n === 2) {
            return $noun[1];
        }

        $words = self::arabicNumber($n);

        // A round number's last word joins the noun (construct): a dual drops its ن ("مئتا دولار", "ألفا دولار")
        // and a scale word its accusative ("خمسون ألف دولار", not "خمسون ألفاً دولار").
        if ($n % 100 === 0) {
            $words = preg_replace('/(مئتا|ألفا|مليونا|مليارا)ن$/u', '$1', $words) ?? $words;
        }
        if ($n % 1000 === 0) {
            $words = preg_replace('/(ألف|مليون|مليار)اً$/u', '$1', $words) ?? $words;
        }

        return $words.' '.$noun[self::arabicNounForm($n)];
    }

    /** Which form a noun takes after $n (>= 3): 2 plural, 3 accusative singular, 4 genitive singular. */
    private static function arabicNounForm(int $n): int
    {
        $last = $n % 100;

        return match (true) {
            $last >= 3 && $last <= 10 => 2,
            $last >= 11 => 3,
            default => 4,
        };
    }

    /** 1234 -> "ألف ومئتان وأربعة وثلاثون". */
    private static function arabicNumber(int $n): string
    {
        $groups = [];
        for ($scale = 0; $n > 0; $scale++, $n = intdiv($n, 1000)) {
            $groups[$scale] = $n % 1000;
        }

        $words = [];
        foreach (array_reverse($groups, true) as $scale => $group) {
            if ($group === 0) {
                continue;
            }
            $words[] = $scale === 0 ? self::arabicBelowThousand($group) : self::arabicScale($group, self::AR_SCALES[$scale]);
        }

        return implode(' و', $words);
    }

    /**
     * A count of thousands (millions, ...): ألف، ألفان، ثلاثة آلاف، أحد عشر ألفاً، مئة ألف، مئتا ألف،
     * مئة وخمسون ألفاً.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string}  $noun
     */
    private static function arabicScale(int $group, array $noun): string
    {
        $hundreds = intdiv($group, 100);
        $rest = $group % 100;

        if ($group < 100) {
            return match (true) {
                $group === 1 => $noun[0],
                $group === 2 => $noun[1],
                default => self::arabicBelowHundred($group).' '.$noun[self::arabicNounForm($group)],
            };
        }

        if ($rest === 0) {
            // "مئتا ألف": مئتان loses its ن before the noun.
            return ($hundreds === 2 ? 'مئتا' : self::AR_HUNDREDS[$hundreds]).' '.$noun[4];
        }

        // "مئة وألف", "مئة وألفان", "مئة وثلاثة آلاف", "مئة وخمسون ألفاً".
        return self::AR_HUNDREDS[$hundreds].' و'.self::arabicScale($rest, $noun);
    }

    private static function arabicBelowThousand(int $n): string
    {
        $hundreds = intdiv($n, 100);
        $rest = $n % 100;

        $words = array_filter([
            $hundreds > 0 ? self::AR_HUNDREDS[$hundreds] : null,
            $rest > 0 ? self::arabicBelowHundred($rest) : null,
        ]);

        return implode(' و', $words);
    }

    private static function arabicBelowHundred(int $n): string
    {
        return match (true) {
            $n <= 10 => self::AR_ONES[$n],
            $n <= 12 => self::AR_TEENS[$n],
            $n < 20 => self::AR_ONES[$n - 10].' عشر',
            $n % 10 === 0 => self::AR_TENS[intdiv($n, 10)],
            default => self::AR_ONES[$n % 10].' و'.self::AR_TENS[intdiv($n, 10)],
        };
    }
}
