<?php

namespace App\Notifications;

use App\Models\Property;
use App\Support\Money;

/**
 * The monthly reminder: one per client who owes, with the total and, if several properties owe, each of them.
 */
class BalanceReminder extends ClientNotification
{
    /**
     * @param  list<array{id: int, name: string, kind: string, cents: int}>  $properties  the client's properties that owe
     *                                                                                    (before properties: id, number, cents)
     */
    public function __construct(public array $properties) {}

    public function kind(): string
    {
        return 'balance';
    }

    public function params(): array
    {
        return ['apartments' => $this->properties];
    }

    public static function render(array $params): string
    {
        $apartments = $params['apartments'] ?? [];
        $total = Money::format((int) array_sum(array_column($apartments, 'cents')));

        if (count($apartments) === 1) {
            return __('notification-texts.balance', ['amount' => $total]);
        }

        $lines = array_map(fn (array $owing): string => __('notification-texts.balance_property', [
            'property' => self::propertyLabel(isset($owing['kind']) ? $owing : ['name' => $owing['number'] ?? $owing['name'] ?? '']),
            'amount' => Money::format((int) $owing['cents']),
        ]), $apartments);

        return __('notification-texts.balance_properties', [
            'amount' => $total,
            'apartments' => implode(__('notification-texts.list_separator'), $lines),
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.balance_title');
    }

    /**
     * One property that owes: what BalanceReminder saves for it.
     *
     * @return array{id: int, name: string, kind: string, cents: int}
     */
    public static function owing(Property $property): array
    {
        return ['id' => $property->id, ...self::propertyParams($property), 'cents' => $property->balanceCents()];
    }

    /** The property, or the client's home when several properties owe. */
    public function url(): string
    {
        return count($this->properties) === 1
            ? route('client.properties.show', $this->properties[0]['id'], false)
            : route('client.home', [], false);
    }
}
