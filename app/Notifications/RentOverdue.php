<?php

namespace App\Notifications;

use App\Models\RentInstallment;
use App\Support\Money;

/**
 * Rent was not paid (in full) by its due date: sent once per installment (notifications:rent-reminders), one
 * message for a lease however many of its installments went late at once. It gives everything overdue on the
 * lease, with the oldest due date.
 */
class RentOverdue extends LeaseNotification
{
    public string $dueOn;

    public int $cents;

    /** How many installments the amount covers. */
    public int $count = 1;

    public static function for(RentInstallment $installment): self
    {
        $notification = new self(...self::about($installment->lease));
        $lease = $installment->lease->load(['installments' => fn ($q) => $q->withSum('payments', 'amount_cents')]);
        $notification->dueOn = ($lease->oldestOverdue() ?? $installment)->due_on->toDateString();
        $notification->cents = $lease->overdueCents();
        $notification->count = $lease->overdueCount();

        return $notification;
    }

    public function kind(): string
    {
        return 'rent';
    }

    public function params(): array
    {
        return ['date' => $this->dueOn, 'cents' => $this->cents, 'property' => $this->property, 'overdue' => true, 'count' => $this->count];
    }

    public static function render(array $params): string
    {
        return __(($params['count'] ?? 1) > 1 ? 'notification-texts.rent_overdue_total' : 'notification-texts.rent_overdue', [
            'amount' => Money::format((int) ($params['cents'] ?? 0)),
            'date' => self::date((string) ($params['date'] ?? 'today')),
            'property' => self::propertyLabel((array) ($params['property'] ?? [])),
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.rent_overdue_title');
    }
}
