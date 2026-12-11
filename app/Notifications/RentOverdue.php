<?php

namespace App\Notifications;

use App\Models\RentInstallment;
use App\Support\Money;

/**
 * Rent was not paid (in full) by its due date: sent once per installment (notifications:rent-reminders).
 */
class RentOverdue extends LeaseNotification
{
    public string $dueOn;

    public int $cents;

    public static function for(RentInstallment $installment): self
    {
        $notification = new self(...self::about($installment->lease));
        $notification->dueOn = $installment->due_on->toDateString();
        $notification->cents = $installment->remainingCents();

        return $notification;
    }

    public function kind(): string
    {
        return 'rent';
    }

    public function params(): array
    {
        return ['date' => $this->dueOn, 'cents' => $this->cents, 'property' => $this->property, 'overdue' => true];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.rent_overdue', [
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
