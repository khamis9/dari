<?php

namespace App\Notifications;

use App\Models\Expense;
use App\Models\Property;
use App\Support\Money;

/**
 * A new expense, for each client it was charged to: one per charged property, with that property's share.
 * Sent when an expense is created only; editing or deleting one sends nothing.
 */
class NewExpense extends ClientNotification
{
    public function __construct(public Expense $expense, public Property $property, public int $shareCents) {}

    /**
     * Call after the expense's charges were created.
     */
    public static function sendFor(Expense $expense): void
    {
        $charges = $expense->charges()->with('property.owner', 'property.building')->where('amount_cents', '>', 0)->get();

        foreach ($charges as $charge) {
            $client = $charge->property->owner;

            if ($client?->isClient()) {
                $client->notify(new self($expense, $charge->property, $charge->amount_cents));
            }
        }
    }

    /** The expense is being deleted: its notifications go too. */
    public static function forgetFor(Expense $expense): void
    {
        static::forgetAbout('expense_id', $expense->id);
    }

    public function kind(): string
    {
        return 'expense';
    }

    public function params(): array
    {
        return array_filter([
            'title' => $this->expense->title,
            // A yearly fee is named in the reader's language, from its years.
            'fee' => $this->expense->isYearlyFee() ? [(int) $this->expense->expense_date->format('Y'), (int) $this->expense->expense_date->format('Y') + 1] : null,
            'cents' => $this->shareCents,
            'property' => self::propertyParams($this->property),
        ], fn (mixed $value): bool => $value !== null);
    }

    public static function render(array $params): string
    {
        $fee = $params['fee'] ?? null;

        return __('notification-texts.new_expense', [
            'title' => is_array($fee) ? __('Yearly fee :from – :to', ['from' => $fee[0], 'to' => $fee[1]]) : ($params['title'] ?? ''),
            'amount' => Money::format((int) ($params['cents'] ?? 0)),
            // Saved before properties: the apartment's number.
            'property' => self::propertyLabel($params['property'] ?? ['name' => $params['apartment'] ?? '']),
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.expense_title');
    }

    public function url(): string
    {
        return route('client.expenses.show', [$this->property, $this->expense], false);
    }

    protected function subject(): array
    {
        return ['expense_id' => $this->expense->id, 'property_id' => $this->property->id];
    }

    protected function building(): ?string
    {
        return $this->property->isUnit() ? $this->property->building?->name : null;
    }
}
