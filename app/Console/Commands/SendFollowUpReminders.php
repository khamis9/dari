<?php

namespace App\Console\Commands;

use App\Enums\ServiceType;
use App\Models\Contract;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Notifications\Admin\FollowUpDue;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Scheduled daily in routes/console.php (Beirut time): the admins are told of each follow-up payment
 * Service::DUE_SOON_DAYS days before its due date, and on the due date when it is still not paid. Once each.
 */
class SendFollowUpReminders extends Command
{
    protected $signature = 'notifications:follow-ups';

    protected $description = 'Remind the admins of follow-up payments due soon or due now';

    public function handle(): int
    {
        $today = Contract::today()->toDateString();
        $sent = ['soon' => 0, 'now' => 0];

        ServiceItem::query()
            ->due()
            ->whereNull('due_notified_at')
            ->whereHas('service', fn (Builder $service) => $service->where('type', ServiceType::FollowUp->value))
            ->with('service.property.building', 'service.client')
            ->chunkById(100, function ($items) use ($today, &$sent): void {
                foreach ($items as $item) {
                    /** @var ServiceItem $item */
                    $now = $item->due_on->toDateString() <= $today;

                    if (! $now && $item->due_soon_notified_at !== null) {
                        continue;
                    }

                    FollowUpDue::sendFor($item, $now);
                    $sent[$now ? 'now' : 'soon']++;

                    // Due now: the "due soon" reminder would be late.
                    $item->forceFill(['due_soon_notified_at' => $item->due_soon_notified_at ?? now(), 'due_notified_at' => $now ? now() : null])->save();
                }
            });

        $this->info("Follow-up payment reminders: {$sent['soon']} due soon, {$sent['now']} due now");

        return self::SUCCESS;
    }
}
