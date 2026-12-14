<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Schedule
|--------------------------------------------------------------------------
|
| One cron entry runs everything, also on shared hosting (docs/notifications.md):
|     * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
|
*/

// Last day of every month (28, 29, 30 or 31), Beirut time: clients who owe get their balance.
Schedule::command('notifications:monthly-reminder')
    ->lastDayOfMonth(config('building.monthly_reminder_at'))
    ->timezone('Asia/Beirut');

// Every morning, Beirut time: clients whose yearly contract renews within 30 days get one reminder.
Schedule::command('notifications:contract-renewals')
    ->dailyAt('09:00')
    ->timezone('Asia/Beirut');

// Every morning, Beirut time: tenants are reminded of rent due within 7 days, rent overdue (once per
// installment) and their lease's renewal 60 and 30 days before it.
Schedule::command('notifications:rent-reminders')
    ->dailyAt('09:00')
    ->timezone('Asia/Beirut');

// Every morning, Beirut time: the admins are told of follow-up payments due in 7 days, and due today.
Schedule::command('notifications:follow-ups')
    ->dailyAt('09:00')
    ->timezone('Asia/Beirut');

// Every night, Beirut time: the database and all uploaded files, in storage/app/private/backups, 14 days kept.
Schedule::command('backup:database')
    ->dailyAt(config('building.backup.at'))
    ->timezone('Asia/Beirut')
    ->withoutOverlapping(60);

// Sends the queued notifications (database queue), then exits: no long-running worker needed.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(10);
