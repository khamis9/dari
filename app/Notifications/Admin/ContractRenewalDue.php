<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\Contract;

/** A client's yearly contract renews within 30 days. Sent once per renewal date. */
class ContractRenewalDue extends AdminNotification
{
    public function __construct(public Contract $contract) {}

    public static function sendFor(Contract $contract): void
    {
        (new self($contract))->toAdmins();
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::Renewal;
    }

    public function params(): array
    {
        return [
            'name' => $this->contract->client->name,
            'date' => $this->contract->renews_on->toDateString(),
        ];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.admin_contract_renewal', [
            'name' => $params['name'] ?? '',
            'date' => self::date((string) ($params['date'] ?? '')),
        ]);
    }

    public function url(): string
    {
        return route('admin.clients.show', $this->contract->client_id, false);
    }
}
