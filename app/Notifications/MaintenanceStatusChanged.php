<?php

namespace App\Notifications;

use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use App\Support\Locales;

/**
 * A maintenance request moved to another status: for the person who sent it (client, tenant or concierge).
 */
class MaintenanceStatusChanged extends ClientNotification
{
    /** The status when it was sent: the request may have moved on before the queue runs. */
    public string $status;

    public function __construct(public MaintenanceRequest $maintenanceRequest)
    {
        $this->status = $maintenanceRequest->status->value;
    }

    /** Call after the new status was saved. */
    public static function sendFor(MaintenanceRequest $request): void
    {
        $requester = $request->requester;

        if ($requester !== null && ! $requester->isDeactivated()) {
            $requester->notify(new self($request));
        }
    }

    /** The request is being deleted: its notifications go too. */
    public static function forgetFor(MaintenanceRequest $request): void
    {
        static::forgetAbout('maintenance_request_id', $request->id);
    }

    public function kind(): string
    {
        return 'maintenance';
    }

    public function params(): array
    {
        return [
            'status' => $this->status,
            'category' => $this->maintenanceRequest->category->value,
            'property' => self::propertyParams($this->maintenanceRequest->property),
        ];
    }

    public static function render(array $params): string
    {
        $status = MaintenanceStatus::tryFrom((string) ($params['status'] ?? ''));
        $property = (array) ($params['property'] ?? []);

        // An invisible left-to-right mark before a unit number, or Arabic text turns "3B" into "B3".
        if (Locales::dir() === 'rtl' && ($property['kind'] ?? null) !== 'named') {
            $property['name'] = "\u{200E}".($property['name'] ?? '');
        }

        return __('notification-texts.maintenance_status', [
            'property' => self::propertyLabel($property),
            'status' => $status?->label() ?? '',
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.maintenance_title');
    }

    public function url(): string
    {
        return route('maintenance.show', $this->maintenanceRequest, false);
    }

    protected function subject(): array
    {
        return ['maintenance_request_id' => $this->maintenanceRequest->id];
    }

    protected function building(): ?string
    {
        $property = $this->maintenanceRequest->property;

        return $property->isUnit() ? $property->building?->name : null;
    }
}
