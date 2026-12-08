<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Apartment;
use App\Models\User;
use App\Notifications\BalanceReminder;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Scheduled in routes/console.php for the last day of every month (Beirut time): every owner who owes
 * gets one notification with their balance. Settled owners and owners in credit get nothing.
 */
class SendMonthlyReminders extends Command
{
    protected $signature = 'notifications:monthly-reminder';

    protected $description = 'Notify every owner with a balance due of what they owe';

    public function handle(): int
    {
        $sent = 0;

        User::query()
            ->where('role', Role::Owner)
            ->whereHas('apartments')
            ->with(['apartments' => fn ($query) => $query
                ->withSum('charges', 'amount_cents')
                ->withSum('payments', 'amount_cents')
                ->orderBy('building_id')->orderBy('number')])
            ->chunkById(100, function (Collection $owners) use (&$sent): void {
                foreach ($owners as $owner) {
                    /** @var User $owner */
                    $owing = array_values($owner->apartments
                        ->filter(fn (Apartment $apartment): bool => $apartment->balanceCents() > 0)
                        ->map(fn (Apartment $apartment): array => [
                            'id' => $apartment->id,
                            'number' => $apartment->number,
                            'cents' => $apartment->balanceCents(),
                        ])
                        ->all());

                    if ($owing !== []) {
                        $owner->notify(new BalanceReminder($owing));
                        $sent++;
                    }
                }
            });

        $this->info("Balance reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
