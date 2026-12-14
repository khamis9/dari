<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\MaintenanceRequest;

/** A client, tenant or concierge sent a maintenance request. */
class NewMaintenanceRequest extends AdminNotification
{
    public function __construct(public MaintenanceRequest $maintenanceRequest) {}

    public static function sendFor(MaintenanceRequest $request): void
    {
        (new self($request))->toAdmins();
    }

    /** The request is being deleted: its notifications go too. */
    public static function forgetFor(MaintenanceRequest $request): void
    {
        static::forgetAbout('maintenance_request_id', $request->id);
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::Maintenance;
    }

    public function params(): array
    {
        return [
            'name' => (string) $this->maintenanceRequest->requester?->name,
            'property' => self::propertyParams($this->maintenanceRequest->property),
        ];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.admin_maintenance', [
            'name' => $params['name'] ?? '',
            'property' => self::place((array) ($params['property'] ?? [])),
        ]);
    }

    public function url(): string
    {
        return route('admin.maintenance.show', $this->maintenanceRequest, false);
    }

    protected function subject(): array
    {
        return ['maintenance_request_id' => $this->maintenanceRequest->id];
    }

    protected function building(): ?string
    {
        return self::buildingName($this->maintenanceRequest->property);
    }
}
