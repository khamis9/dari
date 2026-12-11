<?php

namespace App\Notifications;

use App\Models\Lease;

/**
 * The lease renews soon: sent 60 and 30 days before its renewal date, once each (notifications:rent-reminders).
 */
class LeaseRenewal extends LeaseNotification
{
    public string $renewsOn;

    public static function for(Lease $lease): self
    {
        $notification = new self(...self::about($lease));
        $notification->renewsOn = $lease->renews_on->toDateString();

        return $notification;
    }

    public function kind(): string
    {
        return 'lease';
    }

    public function params(): array
    {
        return ['date' => $this->renewsOn, 'property' => $this->property];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.lease_renewal', [
            'date' => self::date((string) ($params['date'] ?? 'today')),
            'property' => self::propertyLabel((array) ($params['property'] ?? [])),
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.lease_renewal_title');
    }
}
