<?php

namespace App\Console\Commands;

use App\Models\Lease;
use App\Models\RentInstallment;
use App\Notifications\Admin\LeaseRenewalDue;
use App\Notifications\Admin\RentWentOverdue;
use App\Notifications\LeaseRenewal;
use App\Notifications\RentDueSoon;
use App\Notifications\RentOverdue;
use Illuminate\Console\Command;

/**
 * Scheduled daily in routes/console.php (Beirut time). Tenants (active accounts only) are reminded:
 * - rent due within Lease::DUE_SOON_DAYS days, once per installment;
 * - rent past due and not paid in full, once per installment;
 * - the renewal, 60 and 30 days before it, once each per renewal date (a lease first seen inside 30 days
 *   gets only the 30-day one). Leases already renewed are skipped.
 * The admins are told of overdue rent (once per installment) and of a renewal 30 days before it.
 */
class SendRentReminders extends Command
{
    protected $signature = 'notifications:rent-reminders';

    protected $description = 'Remind tenants of rent due soon, rent overdue and lease renewals';

    public function handle(): int
    {
        $sent = ['due' => 0, 'overdue' => 0, 'renewal' => 0];

        RentInstallment::query()
            ->dueSoon()
            ->whereNull('due_soon_notified_at')
            ->with('lease.tenant', 'lease.property.building')
            ->withSum('payments', 'amount_cents')
            ->chunkById(100, function ($installments) use (&$sent): void {
                foreach ($installments as $installment) {
                    /** @var RentInstallment $installment */
                    if ($this->canNotify($installment->lease)) {
                        $installment->lease->tenant->notify(RentDueSoon::for($installment));
                        $sent['due']++;
                    }

                    $installment->forceFill(['due_soon_notified_at' => now()])->save();
                }
            });

        // One message and one alert for a lease, with its total, even when several installments went late at once.
        RentInstallment::query()
            ->overdue()
            ->whereNull('overdue_notified_at')
            ->with('lease.tenant', 'lease.property.building')
            ->orderBy('sequence')
            ->get()
            ->groupBy('lease_id')
            ->each(function ($installments) use (&$sent): void {
                /** @var RentInstallment $installment */
                $installment = $installments->first();

                if ($this->canNotify($installment->lease)) {
                    $installment->lease->tenant->notify(RentOverdue::for($installment));
                    $sent['overdue']++;
                }

                RentWentOverdue::sendFor($installment);

                // Overdue now: the "due soon" reminder would be late.
                foreach ($installments as $late) {
                    $late->forceFill(['overdue_notified_at' => now(), 'due_soon_notified_at' => $late->due_soon_notified_at ?? now()])->save();
                }
            });

        Lease::query()
            ->renewalDue()
            ->with('tenant', 'property.building', 'nextLease')
            ->chunkById(100, function ($leases) use (&$sent): void {
                foreach ($leases as $lease) {
                    /** @var Lease $lease */
                    $date = $lease->renews_on->toDateString();
                    $days = $lease->daysToRenewal();
                    $notified60 = $lease->renewal_60_notified_for?->toDateString() === $date;
                    $notified30 = $lease->renewal_30_notified_for?->toDateString() === $date;

                    if ($notified30 || ($notified60 && $days > 30)) {
                        continue;
                    }

                    if ($this->canNotify($lease)) {
                        $lease->tenant->notify(LeaseRenewal::for($lease));
                        $sent['renewal']++;
                    }

                    if ($days <= 30) {
                        LeaseRenewalDue::sendFor($lease);
                    }

                    // Inside 30 days both reminders count as sent: the 60-day one would only repeat it.
                    $lease->forceFill([
                        'renewal_60_notified_for' => $date,
                        'renewal_30_notified_for' => $days <= 30 ? $date : $lease->renewal_30_notified_for,
                    ])->save();
                }
            });

        $this->info("Rent reminders sent: {$sent['due']} due soon, {$sent['overdue']} overdue, {$sent['renewal']} renewals");

        return self::SUCCESS;
    }

    private function canNotify(Lease $lease): bool
    {
        return $lease->tenant->isTenant() && ! $lease->tenant->isDeactivated();
    }
}
