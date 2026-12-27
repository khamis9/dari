<?php

namespace App\Support;

use App\Enums\PropertyType;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RentInstallment;
use App\Models\RentPayment;
use App\Models\User;
use App\Pdf\Documents;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * wa.me links with a prefilled message (to a client or a tenant), in the receiver's saved language (Arabic by default),
 * whatever language the admin who sends it is using. A message with a PDF can be asked in the other language: the
 * message and the PDF then both use it.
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
            'date' => self::date($payment->payment_date, $locale),
            'balance' => self::balanceLine($property->balanceCents(), $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /**
     * The receipt voucher as a PDF: a signed link that expires, for the client. Null without a client.
     */
    public static function receiptPdfUrl(Payment $payment, ?string $locale = null): ?string
    {
        $property = $payment->property;
        $client = $property->owner;

        if ($client === null) {
            return null;
        }

        $locale ??= $client->preferredLocale();

        return self::link($client, __('whatsapp.receipt_pdf', [
            'number' => $payment->receiptNumber(),
            'place' => self::placeLines($property, $locale),
            'amount' => Money::format($payment->amount_cents),
            'date' => self::date($payment->payment_date, $locale),
            'link' => Documents::sharedReceiptUrl($payment, $locale),
            'days' => Documents::linkDays(),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /**
     * An account statement as a PDF (signed link that expires), from the admin to the client: one property's,
     * or all the client's properties. Null when the property has no client.
     */
    public static function statementUrl(Property|User $subject, CarbonImmutable $from, CarbonImmutable $to, ?string $locale = null): ?string
    {
        $client = $subject instanceof Property ? $subject->owner : $subject;

        if ($client === null) {
            return null;
        }

        return self::link($client, self::statementText($client, $subject, $from, $to, $locale ?? $client->preferredLocale()));
    }

    /**
     * A client sends their own statement on (to anyone they pick in WhatsApp): the same message, in their
     * current language.
     */
    public static function statementShareUrl(User $client, Property|User $subject, CarbonImmutable $from, CarbonImmutable $to, ?string $locale = null): string
    {
        return 'https://wa.me/?text='.rawurlencode(self::statementText($client, $subject, $from, $to, $locale ?? app()->getLocale()));
    }

    private static function statementText(User $client, Property|User $subject, CarbonImmutable $from, CarbonImmutable $to, string $locale): string
    {
        return __('whatsapp.statement', [
            'name' => $client->firstName(),
            'from' => self::date($from, $locale),
            'to' => self::date($to, $locale),
            'place' => $subject instanceof Property ? self::placeLines($subject, $locale) : __('whatsapp.statement_all', [], $locale),
            'link' => Documents::sharedStatementUrl($subject, $from, $to, $locale),
            'days' => Documents::linkDays(),
            'app' => __(config('app.name'), [], $locale),
        ], $locale);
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
     * A rent reminder to the tenant: everything overdue, with the date of the oldest late installment, or else
     * the next one due. Null when everything is paid. Needs the lease's installments with
     * withSum('payments', 'amount_cents').
     */
    public static function rentReminderUrl(Lease $lease): ?string
    {
        $late = $lease->oldestOverdue();
        $installment = $late ?? $lease->nextDueInstallment();

        if ($installment === null) {
            return null;
        }

        $tenant = $lease->tenant;
        $locale = $tenant->preferredLocale();
        $key = match (true) {
            $late === null => 'whatsapp.rent_due',
            $lease->overdueCount() > 1 => 'whatsapp.rent_overdue_total',
            default => 'whatsapp.rent_overdue',
        };

        return self::link($tenant, __($key, [
            'name' => $tenant->firstName(),
            'place' => self::placeLines($lease->property, $locale),
            'amount' => Money::format($late === null ? $installment->remainingCents() : $lease->overdueCents()),
            'date' => self::date($installment->due_on, $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /** The lease renews soon (or should have): ask the tenant to agree on the renewal. */
    public static function leaseRenewalUrl(Lease $lease): string
    {
        $tenant = $lease->tenant;
        $locale = $tenant->preferredLocale();

        return self::link($tenant, __('whatsapp.lease_renewal', [
            'name' => $tenant->firstName(),
            'place' => self::placeLines($lease->property, $locale),
            'date' => self::date($lease->renews_on, $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /** A rent payment's receipt, as text: the period, the amount and what is still due for that period. */
    public static function rentReceiptUrl(RentPayment $payment): string
    {
        $payment->loadMissing('lease.tenant', 'lease.property.building', 'installment');
        $tenant = $payment->lease->tenant;
        $locale = $tenant->preferredLocale();
        $remaining = $payment->installment->remainingCents();

        return self::link($tenant, __('whatsapp.rent_receipt', [
            'place' => self::placeLines($payment->lease->property, $locale),
            'period' => self::period($payment->installment, $locale),
            'amount' => Money::format($payment->amount_cents),
            'date' => self::date($payment->payment_date, $locale),
            'remaining' => $remaining > 0
                ? __('whatsapp.rent_remaining', ['amount' => Money::format($remaining)], $locale)
                : __('whatsapp.rent_paid', [], $locale),
            'app' => __(config('app.name'), [], $locale),
        ], $locale));
    }

    /** A rent payment's receipt voucher as a PDF: a signed link that expires. */
    public static function rentReceiptPdfUrl(RentPayment $payment, ?string $locale = null): string
    {
        $payment->loadMissing('lease.tenant', 'lease.property.building', 'installment');
        $tenant = $payment->lease->tenant;
        $locale ??= $tenant->preferredLocale();

        return self::link($tenant, __('whatsapp.rent_receipt_pdf', [
            'number' => $payment->receiptNumber(),
            'place' => self::placeLines($payment->lease->property, $locale),
            'period' => self::period($payment->installment, $locale),
            'amount' => Money::format($payment->amount_cents),
            'date' => self::date($payment->payment_date, $locale),
            'link' => Documents::sharedRentReceiptUrl($payment, $locale),
            'days' => Documents::linkDays(),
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
     * Where the money is for: "Building: X / Apartment: 3B" for a unit (or "Office: 3B"), "Property: Villa Faqra" otherwise.
     */
    public static function placeLines(Property $property, string $locale): string
    {
        if (! $property->isUnit()) {
            return __('whatsapp.property_place', ['property' => $property->name], $locale);
        }

        $own = Property::ownTypeName($property->type->value, $locale);

        return __(match (true) {
            $own !== null => 'whatsapp.typed_place',
            $property->type->equals(PropertyType::Commercial) => 'whatsapp.commercial_place',
            default => 'whatsapp.unit_place',
        }, [
            'type' => $own,
            'building' => $property->building->name,
            'unit' => $property->name,
        ], $locale);
    }

    /** "1 January 2027 – 31 March 2027". */
    private static function period(RentInstallment $installment, string $locale): string
    {
        return self::date($installment->period_from, $locale).' – '.self::date($installment->period_to, $locale);
    }

    private static function date(DateTimeInterface $date, string $locale): string
    {
        return Carbon::instance($date)->settings(['locale' => $locale])->translatedFormat('j F Y');
    }
}
