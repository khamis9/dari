<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\Lease;

/** A lease renews within 30 days. Sent once per renewal date. */
class LeaseRenewalDue extends AdminNotification
{
    public function __construct(public Lease $lease) {}

    public static function sendFor(Lease $lease): void
    {
        (new self($lease))->toAdmins();
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::Renewal;
    }

    public function params(): array
    {
        return [
            'name' => $this->lease->tenant->name,
            'property' => self::propertyParams($this->lease->property),
            'date' => $this->lease->renews_on->toDateString(),
        ];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.admin_lease_renewal', [
            'name' => $params['name'] ?? '',
            'property' => self::place((array) ($params['property'] ?? [])),
            'date' => self::date((string) ($params['date'] ?? '')),
        ]);
    }

    public function url(): string
    {
        return route('admin.leases.show', $this->lease, false);
    }

    protected function subject(): array
    {
        return ['lease_id' => $this->lease->id];
    }

    protected function building(): ?string
    {
        return self::buildingName($this->lease->property);
    }
}
