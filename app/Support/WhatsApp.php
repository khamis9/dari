<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\Payment;
use App\Models\User;

/**
 * wa.me links with a prefilled message, always in the owner's saved language (Arabic by default),
 * whatever language the admin who sends it is using.
 */
class WhatsApp
{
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

        $locale = $owner->preferredLocale();

        return self::link($owner, __('whatsapp.receipt', [
            'building' => $apartment->building->name,
            'apartment' => $apartment->number,
            'amount' => Money::format($payment->amount_cents),
            // Month names as written in Lebanon, like the rest of the app ("كانون الأول", not "ديسمبر").
            'date' => $payment->payment_date->settings(['locale' => Locales::dateLocale($locale)])->translatedFormat('j F Y'),
            'balance' => self::balanceLine($apartment->balanceCents(), $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    public static function reminderUrl(Apartment $apartment): ?string
    {
        $owner = $apartment->owner;

        if ($owner === null) {
            return null;
        }

        $locale = $owner->preferredLocale();

        return self::link($owner, __('whatsapp.reminder', [
            'building' => $apartment->building->name,
            'apartment' => $apartment->number,
            'balance' => self::balanceLine($apartment->balanceCents(), $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /** The chat with this user, with nothing written yet. */
    public static function chatUrl(User $to): string
    {
        return 'https://wa.me/'.$to->whatsappPhone();
    }

    /**
     * A reminder to an owner who owes: the usual one when a single apartment owes, one message listing
     * each of them when several do. Null when none does. Needs $owner->apartments with their building.
     */
    public static function ownerReminderUrl(User $owner): ?string
    {
        $owing = $owner->apartments->filter(fn (Apartment $a): bool => $a->balanceCents() > 0)->values();

        if ($owing->count() < 2) {
            return $owing->isEmpty() ? null : self::reminderUrl($owing->first()->setRelation('owner', $owner));
        }

        $locale = $owner->preferredLocale();

        return self::link($owner, __('whatsapp.reminder_several', [
            'apartments' => $owing->map(fn (Apartment $a): string => __('whatsapp.reminder_line', [
                'building' => $a->building->name,
                'apartment' => $a->number,
                'balance' => self::balanceLine($a->balanceCents(), $locale),
            ], $locale))->implode("\n\n"),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /**
     * Invitation with the one-time link where the user creates their own password.
     */
    public static function inviteUrl(User $to, string $setupLink): string
    {
        $locale = $to->preferredLocale();

        return self::link($to, __('whatsapp.invite', [
            'name' => $to->firstName(),
            'link' => $setupLink,
            'days' => AccountSetup::LINK_DAYS,
            'phone' => User::displayPhone($to->phone),
            'app' => __(config('app.name'), [], $locale),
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
}
