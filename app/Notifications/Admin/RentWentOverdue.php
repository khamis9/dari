<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\RentInstallment;
use App\Support\Money;

/**
 * A rent installment passed its due date without being paid in full. Sent once per installment, one alert for a
 * lease however many went late at once; it gives everything overdue on the lease, with the oldest due date.
 */
class RentWentOverdue extends AdminNotification
{
    public function __construct(public RentInstallment $installment) {}

    public static function sendFor(RentInstallment $installment): void
    {
        (new self($installment))->toAdmins();
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::RentOverdue;
    }

    public function params(): array
    {
        $lease = $this->installment->lease;

        $lease->load(['installments' => fn ($q) => $q->withSum('payments', 'amount_cents')]);

        return [
            'cents' => $lease->overdueCents(),
            'count' => $lease->overdueCount(),
            'name' => $lease->tenant->name,
            'property' => self::propertyParams($lease->property),
            'date' => ($lease->oldestOverdue() ?? $this->installment)->due_on->toDateString(),
        ];
    }

    public static function render(array $params): string
    {
        return __(($params['count'] ?? 1) > 1 ? 'notification-texts.admin_rent_overdue_total' : 'notification-texts.admin_rent_overdue', [
            'amount' => Money::format((int) ($params['cents'] ?? 0)),
            'name' => $params['name'] ?? '',
            'property' => self::place((array) ($params['property'] ?? [])),
            'date' => self::date((string) ($params['date'] ?? '')),
        ]);
    }

    public function url(): string
    {
        return route('admin.leases.show', $this->installment->lease_id, false);
    }

    protected function subject(): array
    {
        return ['lease_id' => $this->installment->lease_id];
    }

    protected function building(): ?string
    {
        return self::buildingName($this->installment->lease->property);
    }
}
