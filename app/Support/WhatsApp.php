<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\Payment;
use App\Models\User;

/**
 * wa.me links with a prefilled message, in the owner's saved language (Arabic by default).
 */
class WhatsApp
{
    public const DEFAULT_LOCALE = 'ar';

    public static function link(User $to, string $message): string
    {
        // rawurlencode: UTF-8 percent-encoding, spaces as %20 and new lines as %0A.
        return 'https://wa.me/'.$to->whatsappPhone().'?text='.rawurlencode($message);
    }

    public static function receiptUrl(Payment $payment): ?string
    {
        $apartment = $payment->apartment;
        $owner = $apartment->owner;

        if ($owner === null) {
            return null;
        }

        $locale = self::localeFor($owner);

        return self::link($owner, __('whatsapp.receipt', [
            'building' => $apartment->building->name,
            'apartment' => $apartment->number,
            'amount' => Money::format($payment->amount_cents),
            // Month names as written in Lebanon, like the rest of the app ("كانون الأول", not "ديسمبر").
            'date' => $payment->payment_date->settings(['locale' => Locales::dateLocale($locale)])->translatedFormat('j F Y'),
            'balance' => self::balanceLine($apartment->balanceCents(), $locale),
        ], $locale));
    }

    public static function reminderUrl(Apartment $apartment): ?string
    {
        $owner = $apartment->owner;

        if ($owner === null) {
            return null;
        }

        $locale = self::localeFor($owner);

        return self::link($owner, __('whatsapp.reminder', [
            'building' => $apartment->building->name,
            'apartment' => $apartment->number,
            'balance' => self::balanceLine($apartment->balanceCents(), $locale),
        ], $locale));
    }

    /**
     * "Remaining balance: $X", "Credit: $X" or "Balance: $0.00".
     */
    public static function balanceLine(int $cents, string $locale): string
    {
        $key = match (true) {
            $cents > 0 => 'whatsapp.balance_due',
            $cents < 0 => 'whatsapp.credit',
            default => 'whatsapp.paid_up',
        };

        return __($key, ['amount' => Money::format(abs($cents))], $locale);
    }

    private static function localeFor(User $owner): string
    {
        return Locales::isSupported($owner->locale) ? $owner->locale : self::DEFAULT_LOCALE;
    }
}
