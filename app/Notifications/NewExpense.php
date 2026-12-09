<?php

namespace App\Notifications;

use App\Models\Apartment;
use App\Models\Expense;
use App\Support\Money;

/**
 * A new expense, for each owner it was charged to: one per charged apartment, with that apartment's share.
 * Sent when an expense is created only; editing or deleting one sends nothing.
 */
class NewExpense extends OwnerNotification
{
    public function __construct(public Expense $expense, public Apartment $apartment, public int $shareCents) {}

    /**
     * Call after the expense's charges were created.
     */
    public static function sendFor(Expense $expense): void
    {
        $charges = $expense->charges()->with('apartment.owner')->where('amount_cents', '>', 0)->get();

        foreach ($charges as $charge) {
            $owner = $charge->apartment->owner;

            if ($owner?->isOwner()) {
                $owner->notify(new self($expense, $charge->apartment, $charge->amount_cents));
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
        return [
            'title' => $this->expense->title,
            'cents' => $this->shareCents,
            'apartment' => $this->apartment->number,
        ];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.new_expense', [
            'title' => $params['title'] ?? '',
            'amount' => Money::format((int) ($params['cents'] ?? 0)),
            'apartment' => $params['apartment'] ?? '',
        ]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.expense_title');
    }

    public function url(): string
    {
        return route('owner.expenses.show', [$this->apartment, $this->expense], false);
    }

    protected function subject(): array
    {
        return ['expense_id' => $this->expense->id, 'apartment_id' => $this->apartment->id];
    }

    protected function building(): ?string
    {
        return $this->expense->building?->name;
    }
}
