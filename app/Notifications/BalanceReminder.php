<?php

namespace App\Notifications;

use App\Support\Money;

/**
 * The monthly reminder: one per owner who owes, with the total and, if several apartments owe, each of them.
 */
class BalanceReminder extends OwnerNotification
{
    /**
     * @param  list<array{id: int, number: string, cents: int}>  $apartments  the owner's apartments that owe
     */
    public function __construct(public array $apartments) {}

    public function kind(): string
    {
        return 'balance';
    }

    public function params(): array
    {
        return ['apartments' => $this->apartments];
    }

    public static function render(array $params): string
    {
        $apartments = $params['apartments'] ?? [];
        $total = Money::format((int) array_sum(array_column($apartments, 'cents')));

        if (count($apartments) === 1) {
            return __('notification-texts.balance', ['amount' => $total]);
        }

        $lines = array_map(fn (array $apartment): string => __('notification-texts.balance_apartment', [
            'apartment' => $apartment['number'],
            'amount' => Money::format((int) $apartment['cents']),
        ]), $apartments);

        return __('notification-texts.balance_apartments', [
            'amount' => $total,
            'apartments' => implode(__('notification-texts.list_separator'), $lines),
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.balance_title');
    }

    /** The apartment, or the owner's home when several apartments owe. */
    public function url(): string
    {
        return count($this->apartments) === 1
            ? route('owner.apartments.show', $this->apartments[0]['id'], false)
            : route('owner.home', [], false);
    }
}
