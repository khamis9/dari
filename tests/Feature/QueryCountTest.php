<?php

use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\BalanceReminder;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use Illuminate\Support\Facades\DB;

/*
| No N+1 queries: each page runs the same number of queries for a small and a 3x larger portfolio.
| (Outside production a lazy load inside a loop also throws: AppServiceProvider.)
*/

/**
 * $size buildings with $size apartments each (half of them owned by one owner), $size expenses per
 * building, payments, announcements and notifications.
 *
 * @return array{owner: User, building: Building, apartment: Apartment, expense: Expense}
 */
function portfolio(int $size): array
{
    $owner = User::factory()->owner()->create();
    $others = User::factory()->owner()->count(2)->create();

    foreach (range(1, $size) as $b) {
        $building = Building::factory()->create(['photo_path' => $b % 2 ? "buildings/{$b}.jpg" : null]);

        foreach (range(1, $size) as $n) {
            Apartment::create([
                'building_id' => $building->id, 'number' => "{$n}", 'floor' => $n, 'area' => 50 + $n * 10,
                // One apartment per building without an owner, half of the rest the test owner's.
                'owner_id' => $n === 1 ? null : ($n % 2 === 0 ? $owner->id : $others->random()->id),
            ]);
        }

        foreach (range(1, $size) as $e) {
            $expense = Expense::create(['building_id' => $building->id, 'title' => "Expense {$e}", 'amount_cents' => 1000 * $e + 7, 'expense_date' => "2026-11-{$e}"]);
            $expense->recalculateCharges();
            NewExpense::sendFor($expense);
        }

        // Payments on every other apartment: some settle, some stay owing, some have none (null sums).
        foreach ($building->apartments()->get() as $apartment) {
            if ($apartment->id % 2 === 0) {
                Payment::create(['apartment_id' => $apartment->id, 'amount_cents' => 500, 'payment_date' => '2026-12-01', 'method' => 'cash', 'notes' => 'cash']);
            }
        }

        foreach (range(1, $size) as $a) {
            NewAnnouncement::sendFor(Announcement::create(['building_id' => $building->id, 'title' => "Notice {$a}", 'body' => 'Body', 'announcement_date' => '2026-12-0'.$a]));
        }
    }

    $owner->notify(new BalanceReminder([['id' => $owner->apartments()->value('id'), 'number' => '3', 'cents' => 1000]]));

    $building = Building::orderByDesc('id')->firstOrFail();
    $apartment = $owner->apartments()->where('building_id', $building->id)->firstOrFail();

    return ['owner' => $owner, 'building' => $building, 'apartment' => $apartment, 'expense' => $building->expenses()->firstOrFail()];
}

function queriesFor(User $user, string $url): int
{
    test()->actingAs($user)->get($url)->assertOk();
    auth()->forgetGuards();

    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->actingAs($user)->get($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

test('pages run a fixed number of queries, whatever the amount of data', function (Closure $page, int $max) {
    $admin = User::factory()->admin()->create();

    $small = portfolio(2);
    $smallCount = queriesFor(...$page($admin, $small));

    // Same shape, 3x the buildings, apartments, expenses, payments, announcements and notifications.
    $large = portfolio(6);
    $largeCount = queriesFor(...$page($admin, $large));

    expect($largeCount)->toBe($smallCount)->toBeLessThanOrEqual($max);
})->with([
    'admin home' => [fn ($admin, $p) => [$admin, route('admin.home')], 12],
    'building page' => [fn ($admin, $p) => [$admin, route('admin.buildings.show', $p['building'])], 12],
    'admin apartment page' => [fn ($admin, $p) => [$admin, route('admin.apartments.show', $p['apartment'])], 12],
    'admin expense page' => [fn ($admin, $p) => [$admin, route('admin.expenses.show', $p['expense'])], 12],
    'owners list' => [fn ($admin, $p) => [$admin, route('admin.owners.index')], 12],
    'owner home' => [fn ($admin, $p) => [$p['owner'], route('owner.home')], 12],
    'owner apartment page' => [fn ($admin, $p) => [$p['owner'], route('owner.apartments.show', $p['apartment'])], 12],
    'notifications page' => [fn ($admin, $p) => [$p['owner'], route('owner.notifications.index')], 12],
]);
