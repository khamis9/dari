<?php

namespace App\Support;

use App\Enums\PropertyType;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * wa.me links with a prefilled message, always in the receiver's saved language (Arabic by default),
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
        $property = $payment->property;
        $client = $property->owner;

        if ($client === null) {
            return null;
        }

        $locale = $client->preferredLocale();

        return self::link($client, __('whatsapp.receipt', [
            'place' => self::placeLines($property, $locale),
            'amount' => Money::format($payment->amount_cents),
            // Month names as written in Lebanon, like the rest of the app ("كانون الأول", not "ديسمبر").
            'date' => self::date($payment->payment_date, $locale),
            'balance' => self::balanceLine($property->balanceCents(), $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    public static function reminderUrl(Property $property): ?string
    {
        $client = $property->owner;

        if ($client === null) {
            return null;
        }

        $locale = $client->preferredLocale();

        return self::link($client, __('whatsapp.reminder', [
            'place' => self::placeLines($property, $locale),
            'balance' => self::balanceLine($property->balanceCents(), $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /** The chat with this user, with nothing written yet. */
    public static function chatUrl(User $to): string
    {
        return 'https://wa.me/'.$to->whatsappPhone();
    }

    /**
     * A reminder to a client who owes: the usual one when a single property owes, one message listing
     * each of them when several do. Null when none does. Needs $client->properties with their building.
     */
    public static function clientReminderUrl(User $client): ?string
    {
        $owing = $client->properties->filter(fn (Property $p): bool => $p->balanceCents() > 0)->values();

        if ($owing->count() < 2) {
            return $owing->isEmpty() ? null : self::reminderUrl($owing->first()->setRelation('owner', $client));
        }

        $locale = $client->preferredLocale();

        return self::link($client, __('whatsapp.reminder_several', [
            'apartments' => $owing->map(fn (Property $p): string => __('whatsapp.reminder_line', [
                'place' => self::placeLines($p, $locale),
                'balance' => self::balanceLine($p->balanceCents(), $locale),
            ], $locale))->implode("\n\n"),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /**
     * Reminder that a yearly contract renews soon (or should have): its date and, if any, the fee.
     */
    public static function renewalUrl(Contract $contract): ?string
    {
        $client = $contract->client;

        if (! $contract->isYearly() || $contract->renews_on === null) {
            return null;
        }

        $locale = $client->preferredLocale();

        return self::link($client, __('whatsapp.renewal', [
            'name' => $client->firstName(),
            'date' => self::date($contract->renews_on, $locale),
            'fee' => $contract->hasFee() ? "\n".__('whatsapp.renewal_fee', ['amount' => Money::format($contract->yearly_fee_cents)], $locale) : '',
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

    /**
     * Where the money is for: "Building: X / Apartment: 3B" for a unit, "Property: Villa Faqra" otherwise.
     */
    public static function placeLines(Property $property, string $locale): string
    {
        if (! $property->isUnit()) {
            return __('whatsapp.property_place', ['property' => $property->name], $locale);
        }

        return __($property->type === PropertyType::Commercial ? 'whatsapp.commercial_place' : 'whatsapp.unit_place', [
            'building' => $property->building->name,
            'unit' => $property->name,
        ], $locale);
    }

    private static function date(DateTimeInterface $date, string $locale): string
    {
        return Carbon::instance($date)->settings(['locale' => Locales::dateLocale($locale)])->translatedFormat('j F Y');
    }
}
