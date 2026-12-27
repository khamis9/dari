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
 * Each document is in one language, English or Arabic, chosen by whoever asks for it (?lang=).
 */
class Documents
{
    public function __construct(private PdfRenderer $renderer) {}

    public function receipt(Payment $payment, string $locale): string
    {
        $payment->loadMissing('property.building', 'property.owner');

        return Locales::with($locale, fn (): string => $this->renderer->render('pdf.receipt', ['payment' => $payment], __('Receipt voucher').' '.$payment->receiptNumber()));
    }

    /** A tenant's rent payment: the same voucher, for the rent of one installment's period. */
    public function rentReceipt(RentPayment $payment, string $locale): string
    {
        $payment->loadMissing('lease.property.building', 'installment');

        return Locales::with($locale, fn (): string => $this->renderer->render('pdf.receipt', ['rentPayment' => $payment], __('Receipt voucher').' '.$payment->receiptNumber()));
    }

    public function statement(Statement $statement, string $locale): string
    {
        return Locales::with($locale, fn (): string => $this->renderer->render('pdf.statement', ['statement' => $statement], __('Statement of account')));
    }

    /** For the logged-in admin or client: a download, or ($print) shown in the browser to print. */
    public static function receiptUrl(Payment $payment, ?string $locale = null, bool $print = false): string
    {
        return route('documents.receipt', ['payment' => $payment, ...self::options($locale, $print)]);
    }

    public static function sharedReceiptUrl(Payment $payment, ?string $locale = null): string
    {
        return URL::temporarySignedRoute('documents.shared.receipt', self::linkExpiry(), ['payment' => $payment, ...self::options($locale)]);
    }

    /** For the logged-in admin or tenant. */
    public static function rentReceiptUrl(RentPayment $payment, ?string $locale = null, bool $print = false): string
    {
        return route('documents.rent-receipt', ['rentPayment' => $payment, ...self::options($locale, $print)]);
    }

    public static function sharedRentReceiptUrl(RentPayment $payment, ?string $locale = null): string
    {
        return URL::temporarySignedRoute('documents.shared.rent-receipt', self::linkExpiry(), ['rentPayment' => $payment, ...self::options($locale)]);
    }

    public static function statementUrl(Property|User $subject, CarbonImmutable $from, CarbonImmutable $to, ?string $locale = null, bool $print = false): string
    {
        $parameters = [...self::period($from, $to), ...self::options($locale, $print)];

        return $subject instanceof Property
            ? route('documents.statements.property', ['property' => $subject, ...$parameters])
            : route('documents.statements.client', ['client' => $subject, ...$parameters]);
    }

    public static function sharedStatementUrl(Property|User $subject, CarbonImmutable $from, CarbonImmutable $to, ?string $locale = null): string
    {
        $parameters = [...self::period($from, $to), ...self::options($locale)];

        return $subject instanceof Property
            ? URL::temporarySignedRoute('documents.shared.statements.property', self::linkExpiry(), ['property' => $subject, ...$parameters])
            : URL::temporarySignedRoute('documents.shared.statements.client', self::linkExpiry(), ['client' => $subject, ...$parameters]);
    }

    public static function linkDays(): int
    {
        return max(1, (int) config('building.documents.link_days', 7));
    }

    public static function linkExpiry(): DateTimeInterface
    {
        return now()->addDays(self::linkDays());
    }

    /** A date in the PDF's language: "11 December 2026", "11 ديسمبر 2026". */
    public static function date(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->settings(['locale' => app()->getLocale()])->translatedFormat('j F Y');
    }

    /**
     * An amount, phone or page number, kept left to right inside an Arabic PDF. An English PDF needs no
     * marks, and its font would draw them as boxes.
     */
    public static function ltr(string $text): string
    {
        return Locales::isRtl() ? "\u{202A}{$text}\u{202C}" : $text;
    }

    /**
     * Text of either language placed in a table cell of the other direction: it is embedded in its own
     * direction (RLE or LRE … PDF), so "Sahat Residence · الشقة 3B" or a date keeps its order. (mPDF takes
     * the direction of a table cell, not of a block inside it.) In an Arabic PDF, text that has any Arabic
     * stays right to left, so "Sahat Residence · الشقة 3B" reads in that order. The left-to-right mark of a
     * unit label becomes an embedding here: the PDF fonts would draw the mark itself as a box.
     */
    public static function text(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $text = preg_replace('/\x{200E}(.+)$/u', "\u{202A}$1\u{202C}", $text);

        preg_match('/[\p{Arabic}\p{Latin}]/u', $text, $m);
        $arabic = isset($m[0]) && preg_match('/\p{Arabic}/u', $m[0]) === 1;

        return match (true) {
            $arabic && ! Locales::isRtl() => "\u{202B}{$text}\u{202C}",
            Locales::isRtl() && preg_match('/\p{Arabic}/u', $text) !== 1 => "\u{202A}{$text}\u{202C}",
            default => $text,
        };
    }

    /**
     * @return array{lang?: string, print?: int}
     */
    private static function options(?string $locale, bool $print = false): array
    {
        return [...($locale === null ? [] : ['lang' => $locale]), ...($print ? ['print' => 1] : [])];
    }

    /**
     * @return array{from: string, to: string}
     */
    private static function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }
}
