<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Property;
use App\Models\User;
use App\Notifications\BalanceReminder;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Scheduled in routes/console.php for the last day of every month (Beirut time): every client who owes
 * gets one notification with their balance. Settled clients and clients in credit get nothing.
 */
class SendMonthlyReminders extends Command
{
    protected $signature = 'notifications:monthly-reminder';

    protected $description = 'Notify every client with a balance due of what they owe';

    public function handle(): int
    {
        $sent = 0;

        User::query()
            ->where('role', Role::Client)
            ->whereHas('properties')
            ->with(['properties' => fn ($query) => $query
                ->withSum('charges', 'amount_cents')
                ->withSum('payments', 'amount_cents')
                ->orderBy('building_id')->orderBy('name')])
            ->chunkById(100, function (Collection $clients) use (&$sent): void {
                foreach ($clients as $client) {
                    /** @var User $client */
                    $owing = array_values($client->properties
                        ->filter(fn (Property $property): bool => $property->balanceCents() > 0)
                        ->map(BalanceReminder::owing(...))
                        ->all());

                    if ($owing !== []) {
                        $client->notify(new BalanceReminder($owing));
                        $sent++;
                    }
                }
            });

        $this->info("Balance reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
