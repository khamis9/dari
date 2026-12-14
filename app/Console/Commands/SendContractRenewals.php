<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Notifications\Admin\ContractRenewalDue;
use App\Notifications\ContractRenewal;
use Illuminate\Console\Command;

/**
 * Scheduled daily in routes/console.php (Beirut time): every client whose yearly contract renews within
 * Contract::DUE_WITHIN_DAYS days (or is overdue) is reminded, once per renewal date,
 * and the admins are told.
 */
class SendContractRenewals extends Command
{
    protected $signature = 'notifications:contract-renewals';

    protected $description = 'Remind clients whose yearly contract renews soon';

    public function handle(): int
    {
        $sent = 0;

        Contract::query()
            ->due()
            ->with('client')
            ->chunkById(100, function ($contracts) use (&$sent): void {
                foreach ($contracts as $contract) {
                    /** @var Contract $contract */
                    if ($contract->renewal_notified_for?->toDateString() === $contract->renews_on->toDateString()) {
                        continue;
                    }

                    if ($contract->client->isClient() && ! $contract->client->isDeactivated()) {
                        $contract->client->notify(ContractRenewal::for($contract));
                        $sent++;
                    }

                    ContractRenewalDue::sendFor($contract);

                    $contract->forceFill(['renewal_notified_for' => $contract->renews_on])->save();
                }
            });

        $this->info("Renewal reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
