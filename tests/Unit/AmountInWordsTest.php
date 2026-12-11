<?php

use App\Support\AmountInWords;

/*
| Receipt vouchers write the amount in words, in English and in Arabic. Arabic changes the counted noun
| with the number: دولار واحد، دولاران، 3–10 دولارات، 11–99 دولاراً، 100 دولار; and a round thousand or
| million joins the noun (خمسون ألف دولار, ألفا دولار).
*/

test('amounts in English words', function (int $cents, string $words) {
    expect(AmountInWords::english($cents))->toBe($words);
})->with([
    'zero' => [0, 'Zero US dollars'],
    'one cent' => [1, 'One cent'],
    'cents only' => [99, 'Ninety-nine cents'],
    'one dollar' => [100, 'One US dollar'],
    'one dollar one cent' => [101, 'One US dollar and one cent'],
    'teens' => [1900, 'Nineteen US dollars'],
    'hyphenated tens' => [2150, 'Twenty-one US dollars and fifty cents'],
    'hundred and' => [10100, 'One hundred and one US dollars'],
    'thousand and' => [100500, 'One thousand and five US dollars'],
    'everything' => [123456, 'One thousand two hundred and thirty-four US dollars and fifty-six cents'],
    'round thousands' => [25000000, 'Two hundred and fifty thousand US dollars'],
    'the payment limit' => [100000000, 'One million US dollars'],
    'millions' => [123456789, 'One million two hundred and thirty-four thousand five hundred and sixty-seven US dollars and eighty-nine cents'],
]);

test('amounts in Arabic words, with the right form of the noun', function (int $cents, string $words) {
    expect(AmountInWords::arabic($cents))->toBe($words);
})->with([
    'zero' => [0, 'فقط صفر دولار أميركي لا غير'],
    'one cent' => [1, 'فقط سنت واحد لا غير'],
    'two cents' => [2, 'فقط سنتان لا غير'],
    'cents 3-10: plural' => [5, 'فقط خمسة سنتات لا غير'],
    'cents 11-99: accusative' => [99, 'فقط تسعة وتسعون سنتاً لا غير'],
    'one dollar' => [100, 'فقط دولار أميركي واحد لا غير'],
    'two dollars' => [200, 'فقط دولاران أميركيان لا غير'],
    'three dollars' => [300, 'فقط ثلاثة دولارات أميركية لا غير'],
    'ten dollars' => [1000, 'فقط عشرة دولارات أميركية لا غير'],
    'eleven' => [1100, 'فقط أحد عشر دولاراً أميركياً لا غير'],
    'twelve' => [1200, 'فقط اثنا عشر دولاراً أميركياً لا غير'],
    'twenty-one' => [2100, 'فقط واحد وعشرون دولاراً أميركياً لا غير'],
    'one hundred' => [10000, 'فقط مئة دولار أميركي لا غير'],
    'two hundred' => [20000, 'فقط مئتا دولار أميركي لا غير'],
    'two thousand two hundred' => [220000, 'فقط ألفان ومئتا دولار أميركي لا غير'],
    'hundred and one' => [10100, 'فقط مئة وواحد دولار أميركي لا غير'],
    'one thousand' => [100000, 'فقط ألف دولار أميركي لا غير'],
    'two thousand' => [200000, 'فقط ألفا دولار أميركي لا غير'],
    'three thousand' => [300000, 'فقط ثلاثة آلاف دولار أميركي لا غير'],
    'eleven thousand' => [1100000, 'فقط أحد عشر ألف دولار أميركي لا غير'],
    'two hundred thousand' => [20000000, 'فقط مئتا ألف دولار أميركي لا غير'],
    'two hundred and fifty thousand' => [25000000, 'فقط مئتان وخمسون ألف دولار أميركي لا غير'],
    'one million' => [100000000, 'فقط مليون دولار أميركي لا غير'],
    'everything' => [123456, 'فقط ألف ومئتان وأربعة وثلاثون دولاراً أميركياً وستة وخمسون سنتاً لا غير'],
    'thousands with a remainder' => [12345678, 'فقط مئة وثلاثة وعشرون ألفاً وأربعمئة وستة وخمسون دولاراً أميركياً وثمانية وسبعون سنتاً لا غير'],
]);

test('a negative amount, or one too large to write, is refused', function (int $cents) {
    AmountInWords::english($cents);
})->with([-1, 100_000_000_000_000_00])->throws(InvalidArgumentException::class);
