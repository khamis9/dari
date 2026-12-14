<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\Property;
use App\Models\User;

/** A client, tenant or concierge finished setting up their account (created their password). */
class AccountReady extends AdminNotification
{
    public function __construct(public User $user) {}

    public static function sendFor(User $user): void
    {
        if (! $user->isAdmin()) {
            (new self($user))->toAdmins();
        }
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::Account;
    }

    public function params(): array
    {
        return ['name' => $this->user->name, 'role' => $this->user->role->value];
    }

    public static function render(array $params): string
    {
        $role = match ($params['role'] ?? null) {
            'tenant' => 'admin_account_tenant',
            'concierge' => 'admin_account_concierge',
            default => 'admin_account_client',
        };

        return __('notification-texts.'.$role, ['name' => $params['name'] ?? '']);
    }

    public function url(): string
    {
        if ($this->user->isTenant()) {
            return route('admin.tenants.show', $this->user, false);
        }

        if ($this->user->isClient()) {
            return route('admin.clients.show', $this->user, false);
        }

        // A concierge is managed on their building's page.
        $building = Property::query()->contactFor($this->user)->first();

        return $building ? route('admin.buildings.show', $building, false) : route('admin.home', [], false);
    }
}
