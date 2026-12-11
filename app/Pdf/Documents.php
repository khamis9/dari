<?php

namespace App\Pdf;

use App\Models\Payment;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\User;
use App\Support\Locales;
use App\Support\Statement;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * The two PDFs, receipt voucher (for a payment or a rent payment) and account statement, and the links
 * to them: one for the logged-in admin, client or tenant, and a signed one that expires, to send on WhatsApp (it opens without logging in).
 * Both documents carry English and Arabic side by side, whoever opens them.
 */
class Documents
{
    public function __construct(private PdfRenderer $renderer) {}

    public function receipt(Payment $payment): string
    {
        $payment->loadMissing('property.building', 'property.owner');

        return $this->renderer->render('pdf.receipt', ['payment' => $payment], 'Receipt voucher '.$payment->receiptNumber());
    }

    /** A tenant's rent payment: the same voucher, for the rent of one installment's period. */
    public function rentReceipt(RentPayment $payment): string
    {
        $payment->loadMissing('lease.property.building', 'installment');

        return $this->renderer->render('pdf.receipt', ['rentPayment' => $payment], 'Receipt voucher '.$payment->receiptNumber());
    }

    public function statement(Statement $statement): string
    {
        return $this->renderer->render('pdf.statement', ['statement' => $statement], 'Account statement');
    }

    /** Download for the logged-in admin or client. */
    public static function receiptUrl(Payment $payment): string
    {
        return route('documents.receipt', $payment);
    }

    public static function sharedReceiptUrl(Payment $payment): string
    {
        return URL::temporarySignedRoute('documents.shared.receipt', self::linkExpiry(), ['payment' => $payment]);
    }

    /** Download for the logged-in admin or tenant. */
    public static function rentReceiptUrl(RentPayment $payment): string
    {
        return route('documents.rent-receipt', $payment);
    }

    public static function sharedRentReceiptUrl(RentPayment $payment): string
    {
        return URL::temporarySignedRoute('documents.shared.rent-receipt', self::linkExpiry(), ['rentPayment' => $payment]);
    }

    public static function statementUrl(Property|User $subject, CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $subject instanceof Property
            ? route('documents.statements.property', ['property' => $subject, ...self::period($from, $to)])
            : route('documents.statements.client', ['client' => $subject, ...self::period($from, $to)]);
    }

    public static function sharedStatementUrl(Property|User $subject, CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $subject instanceof Property
            ? URL::temporarySignedRoute('documents.shared.statements.property', self::linkExpiry(), ['property' => $subject, ...self::period($from, $to)])
            : URL::temporarySignedRoute('documents.shared.statements.client', self::linkExpiry(), ['client' => $subject, ...self::period($from, $to)]);
    }

    public static function linkDays(): int
    {
        return max(1, (int) config('building.documents.link_days', 7));
    }

    public static function linkExpiry(): DateTimeInterface
    {
        return now()->addDays(self::linkDays());
    }

    /**
     * A date in English and in Arabic (month names as written in Lebanon): ["11 December 2026", "11 كانون الأول 2026"].
     *
     * @return array{0: string, 1: string}
     */
    public static function dates(DateTimeInterface $date): array
    {
        $date = Carbon::instance($date);

        return [
            $date->copy()->settings(['locale' => 'en'])->translatedFormat('j F Y'),
            $date->copy()->settings(['locale' => Locales::dateLocale('ar')])->translatedFormat('j F Y'),
        ];
    }

    /**
     * Text of either language placed inside a left-to-right cell: when it starts as Arabic it is embedded
     * right to left (RLE … PDF), so "Sahat Residence · الشقة 3B" or a date keeps its order. (mPDF takes the
     * direction of a table cell, not of a block inside it.)
     */
    public static function text(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        preg_match('/[\p{Arabic}\p{Latin}]/u', $text, $m);

        return isset($m[0]) && preg_match('/\p{Arabic}/u', $m[0]) === 1 ? "\u{202B}{$text}\u{202C}" : $text;
    }

    /** Arabic text inside a left-to-right cell, embedded right to left. */
    public static function rtl(string $text): string
    {
        return "\u{202B}{$text}\u{202C}";
    }

    /**
     * A translated text in English and in Arabic.
     *
     * @param  array<string, mixed>  $replace
     * @return array{0: string, 1: string}
     */
    public static function t(string $key, array $replace = []): array
    {
        return [__($key, $replace, 'en'), __($key, $replace, 'ar')];
    }

    /**
     * Something whose wording depends on the language, in English and in Arabic.
     *
     * @param  callable(): string  $text
     * @return array{0: string, 1: string}
     */
    public static function both(callable $text): array
    {
        return [Locales::with('en', $text), Locales::with('ar', $text)];
    }

    /**
     * @return array{from: string, to: string}
     */
    private static function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }
}
