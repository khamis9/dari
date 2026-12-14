<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RentPayment;
use App\Support\Money;

/** A payment or a rent payment was recorded: the amount, the property and who collected it. */
class PaymentRecorded extends AdminNotification
{
    public function __construct(public Payment|RentPayment $payment) {}

    public static function sendFor(Payment|RentPayment $payment): void
    {
        (new self($payment))->toAdmins();
    }

    /** The payment is deleted: its notifications go too. */
    public static function forgetFor(Payment|RentPayment $payment): void
    {
        static::forgetAbout($payment instanceof RentPayment ? 'rent_payment_id' : 'payment_id', $payment->id);
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::Payment;
    }

    public function params(): array
    {
        return [
            'rent' => $this->payment instanceof RentPayment,
            'cents' => $this->payment->amount_cents,
            'property' => self::propertyParams($this->property()),
            'collector' => (string) $this->payment->collectedBy?->name,
        ];
    }

    public static function render(array $params): string
    {
        $key = ($params['rent'] ?? false) ? 'admin_rent_payment' : 'admin_payment';

        return __('notification-texts.'.$key, [
            'amount' => Money::format((int) ($params['cents'] ?? 0)),
            'property' => self::place((array) ($params['property'] ?? [])),
            'name' => $params['collector'] ?? '',
        ]);
    }

    public function url(): string
    {
        return $this->payment instanceof RentPayment
            ? route('admin.leases.show', $this->payment->lease_id, false)
            : route('admin.properties.show', $this->payment->property_id, false);
    }

    protected function subject(): array
    {
        return $this->payment instanceof RentPayment
            ? ['rent_payment_id' => $this->payment->id, 'lease_id' => $this->payment->lease_id]
            : ['payment_id' => $this->payment->id];
    }

    protected function building(): ?string
    {
        return self::buildingName($this->property());
    }

    private function property(): Property
    {
        return $this->payment instanceof RentPayment ? $this->payment->lease->property : $this->payment->property;
    }
}
