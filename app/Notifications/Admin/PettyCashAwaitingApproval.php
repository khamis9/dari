<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Models\PettyCashEntry;
use App\Models\User;
use App\Support\Money;

/** An admin recorded a petty cash spending: it counts only once an admin approves it. Removed once decided. */
class PettyCashAwaitingApproval extends AdminNotification
{
    public function __construct(public PettyCashEntry $entry) {}

    /** Also after a correction: the notification about what it was before goes first. */
    public static function sendFor(PettyCashEntry $entry): void
    {
        self::forgetFor($entry);
        (new self($entry))->toAdmins();
    }

    public static function forgetFor(PettyCashEntry $entry): void
    {
        static::forgetAbout('petty_cash_entry_id', $entry->id);
    }

    /** Decided before the queue sent it. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel) && $this->entry->isPending();
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::PettyCash;
    }

    public function params(): array
    {
        return [
            'name' => $this->entry->holder->name,
            'cents' => $this->entry->amount_cents,
            'description' => (string) $this->entry->description,
        ];
    }

    public static function render(array $params): string
    {
        return __('notification-texts.admin_petty_cash', [
            'name' => $params['name'] ?? '',
            'amount' => Money::format((int) ($params['cents'] ?? 0)),
            'description' => $params['description'] ?? '',
        ]);
    }

    public function url(): string
    {
        return route('admin.petty-cash.show', $this->entry, false);
    }

    protected function subject(): array
    {
        return ['petty_cash_entry_id' => $this->entry->id];
    }
}
