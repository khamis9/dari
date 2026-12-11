<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Notifications\BalanceReminder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Notification;

/**
 * The schedule from routes/console.php, defined at the given UTC time (as `schedule:run` does each minute).
 */
function scheduledEvent(string $utc, string $command): Event
{
    test()->travelTo(Carbon::parse($utc, 'UTC'));

    $schedule = new Schedule;
    app()->instance(Schedule::class, $schedule);
    Facade::clearResolvedInstance(Schedule::class);

    require base_path('routes/console.php');

    return collect($schedule->events())->sole(fn (Event $event) => str_contains($event->command, $command));
}

function reminderDueAt(string $utc): bool
{
    return scheduledEvent($utc, 'notifications:monthly-reminder')->isDue(app());
}

test('the reminder runs at 10:00 Beirut on the last day of every month', function (string $utc) {
    expect(reminderDueAt($utc))->toBeTrue();
})->with([
    'February, 28 days' => '2027-02-28 08:00',
    'February, leap year 29 days' => '2028-02-29 08:00',
    '30-day month (summer time, UTC+3)' => '2027-04-30 07:00',
    '30-day month (winter, UTC+2)' => '2026-11-30 08:00',
    '31-day month' => '2027-01-31 08:00',
    'December' => '2026-12-31 08:00',
    '31-day month (summer time)' => '2027-07-31 07:00',
]);

test('the reminder does not run on other days', function (string $utc) {
    expect(reminderDueAt($utc))->toBeFalse();
})->with([
    '28 Feb in a leap year' => '2028-02-28 08:00',
    '29th of a 30-day month' => '2027-04-29 07:00',
    '30th of a 31-day month' => '2027-01-30 08:00',
    'first of the month' => '2027-03-01 08:00',
    'mid month' => '2026-12-15 08:00',
]);

test('the reminder follows Beirut time, not UTC', function () {
    // 10:00 UTC is 12:00 in Beirut (winter), 07:00 UTC is 10:00 in Beirut in summer.
    expect(reminderDueAt('2027-01-31 10:00'))->toBeFalse()
        ->and(reminderDueAt('2027-01-31 08:00'))->toBeTrue()
        ->and(reminderDueAt('2027-07-31 10:00'))->toBeFalse()
        ->and(reminderDueAt('2027-07-31 08:00'))->toBeFalse()
        ->and(reminderDueAt('2027-07-31 07:00'))->toBeTrue()
        ->and(reminderDueAt('2027-01-31 08:01'))->toBeFalse();
});

test('the reminder time is a config value', function () {
    config(['building.monthly_reminder_at' => '18:30']);

    expect(reminderDueAt('2027-01-31 16:30'))->toBeTrue()
        ->and(reminderDueAt('2027-01-31 08:00'))->toBeFalse();
});

test('the queue worker runs every minute and stops when the queue is empty', function () {
    $event = scheduledEvent('2027-03-14 13:37', 'queue:work');

    expect($event->isDue(app()))->toBeTrue()
        ->and($event->command)->toContain('--stop-when-empty')
        ->and($event->withoutOverlapping)->toBeTrue();
});

/** An apartment of $owner charged $charged cents, of which $paid were paid. */
function apartmentWithBalance(Property $building, Expense $expense, ?User $owner, string $number, int $charged, int $paid = 0): Property
{
    $apartment = Property::create(['type' => 'apartment', 'building_id' => $building->id, 'name' => $number, 'area' => 100, 'owner_id' => $owner?->id]);
    Charge::create(['expense_id' => $expense->id, 'property_id' => $apartment->id, 'amount_cents' => $charged]);

    if ($paid > 0) {
        Payment::create(['property_id' => $apartment->id, 'amount_cents' => $paid, 'payment_date' => '2026-12-02', 'method' => 'cash']);
    }

    return $apartment;
}

describe('sending', function () {
    beforeEach(function () {
        config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

        $this->building = Property::factory()->create();
        $this->expense = Expense::create(['property_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 0, 'expense_date' => '2026-12-01']);
    });

    test('only owners who owe are reminded, once each, never the admin', function () {
        $owes = User::factory()->client()->create();
        $several = User::factory()->client()->create();
        $settled = User::factory()->client()->create();
        $credit = User::factory()->client()->create();
        $noApartment = User::factory()->client()->create();
        $admin = User::factory()->admin()->create();

        apartmentWithBalance($this->building, $this->expense, $owes, 'A1', 10000, 2500);
        apartmentWithBalance($this->building, $this->expense, $several, 'B1', 5000);
        apartmentWithBalance($this->building, $this->expense, $several, 'B2', 7000, 1000);
        apartmentWithBalance($this->building, $this->expense, $several, 'B3', 1000, 3000); // credit: not listed
        apartmentWithBalance($this->building, $this->expense, $settled, 'C1', 4000, 4000);
        apartmentWithBalance($this->building, $this->expense, $credit, 'D1', 4000, 9000);
        apartmentWithBalance($this->building, $this->expense, null, 'E1', 9000); // no owner
        Notification::fake();

        $this->artisan('notifications:monthly-reminder')->assertSuccessful();

        Notification::assertSentToTimes($owes, BalanceReminder::class, 1);
        Notification::assertSentToTimes($several, BalanceReminder::class, 1);
        Notification::assertSentTo($several, fn (BalanceReminder $n) => array_column($n->properties, 'name') === ['B1', 'B2']
            && array_column($n->properties, 'cents') === [5000, 6000]);
        Notification::assertNotSentTo([$settled, $credit, $noApartment, $admin], BalanceReminder::class);
        Notification::assertCount(2);
    });

    test('the reminder text gives the balance, listing apartments when several owe, in the owner\'s language', function () {
        $en = User::factory()->client()->create(['locale' => 'en']);
        $ar = User::factory()->client()->create(['locale' => 'ar']);
        $one = apartmentWithBalance($this->building, $this->expense, $en, 'A1', 10000, 2500);
        $b1 = apartmentWithBalance($this->building, $this->expense, $ar, 'B1', 5000);
        $b2 = apartmentWithBalance($this->building, $this->expense, $ar, 'B2', 12000);

        $this->artisan('notifications:monthly-reminder')->assertSuccessful();

        expect($en->notifications()->sole()->data)->toMatchArray([
            'kind' => 'balance',
            'params' => ['apartments' => [['id' => $one->id, 'name' => 'A1', 'kind' => 'apartment', 'cents' => 7500]]],
            'url' => route('client.properties.show', $one, false),
        ])->and($ar->notifications()->sole()->data)->toMatchArray([
            'params' => ['apartments' => [['id' => $b1->id, 'name' => 'B1', 'kind' => 'apartment', 'cents' => 5000], ['id' => $b2->id, 'name' => 'B2', 'kind' => 'apartment', 'cents' => 12000]]],
            'url' => route('client.home', [], false),
        ]);
    });
});
