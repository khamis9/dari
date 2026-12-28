<?php

use App\Enums\ServiceSubtype;
use App\Models\Announcement;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\Service;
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
 * $size buildings with $size units each (half of them owned by one client), a standalone villa, $size expenses per
 * building, payments, announcements and notifications.
 *
 * @return array{owner: User, building: Property, apartment: Property, expense: Expense}
 */
function portfolio(int $size): array
{
    $owner = User::factory()->client()->create();
    $others = User::factory()->client()->count(2)->create();

    foreach (range(1, $size) as $b) {
        $building = Property::factory()->create(['photo_path' => $b % 2 ? "buildings/{$b}.jpg" : null]);

        foreach (range(1, $size) as $n) {
            Property::create(['type' => 'apartment',
                'building_id' => $building->id, 'name' => "{$n}", 'floor' => $n, 'area' => 50 + $n * 10,
                // One apartment per building without an owner, half of the rest the test owner's.
                'owner_id' => $n === 1 ? null : ($n % 2 === 0 ? $owner->id : $others->random()->id),
            ]);
        }

        foreach (range(1, $size) as $e) {
            $expense = Expense::create(['property_id' => $building->id, 'title' => "Expense {$e}", 'amount_cents' => 1000 * $e + 7, 'expense_date' => "2026-11-{$e}"]);
            $expense->recalculateCharges();
            NewExpense::sendFor($expense);
        }

        // Payments on every other apartment: some settle, some stay owing, some have none (null sums).
        foreach ($building->units()->get() as $apartment) {
            if ($apartment->id % 2 === 0) {
                Payment::create(['property_id' => $apartment->id, 'amount_cents' => 500, 'payment_date' => '2026-12-01', 'method' => 'cash', 'notes' => 'cash']);
            }
        }

        // Services of the building and of a client's unit, due soon and already recorded, each with a document.
        foreach ([[$building, ServiceSubtype::Cleaning], [$building, ServiceSubtype::PestControl], [$building->units()->where('owner_id', $owner->id)->first(), ServiceSubtype::MunicipalityFees]] as [$for, $subtype]) {
            $service = Service::create(['property_id' => $for->id, 'subtype' => $subtype, 'frequency' => 'monthly', 'cost_cents' => 5000]);
            foreach (range(1, $size) as $m) {
                $service->planNext("2026-0{$m}-10");
                $item = $service->record($service->openItem->id, ['done_on' => "2026-0{$m}-11", 'amount_cents' => 5000, 'notes' => null], charge: $for->isUnit() ? $for : null);
                $item->attachments()->create(['path' => "attachments/{$item->id}.pdf", 'name' => 'invoice.pdf', 'mime' => 'application/pdf', 'size' => 1000]);
            }
            $service->planNext(now()->toDateString());
            $service->openItem->attachments()->create(['path' => "attachments/open-{$service->id}.pdf", 'name' => 'bill.pdf', 'mime' => 'application/pdf', 'size' => 1000]);
        }

        $holder = User::factory()->admin()->create();
        foreach ([$holder, User::query()->where('role', 'admin')->oldest('id')->first()] as $admin) {
            PettyCashEntry::create(['holder_id' => $admin->id, 'kind' => 'given', 'amount_cents' => 9000, 'entry_date' => '2026-12-01']);
            PettyCashEntry::create(['holder_id' => $admin->id, 'kind' => 'spent', 'amount_cents' => 900, 'entry_date' => '2026-12-02', 'description' => 'Stamps']);
        }

        foreach (range(1, $size) as $a) {
            NewAnnouncement::sendFor(Announcement::create(['property_id' => $building->id, 'title' => "Notice {$a}", 'body' => 'Body', 'announcement_date' => '2026-12-0'.$a]));
        }
    }

    $owner->notify(new BalanceReminder([['id' => $owner->properties()->value('id'), 'name' => '3', 'kind' => 'apartment', 'cents' => 1000]]));

    // A standalone villa of the test client, with its own expense, and a yearly contract.
    $villa = Property::factory()->standalone($owner)->create();
    $villaExpense = Expense::create(['property_id' => $villa->id, 'title' => 'Garden', 'amount_cents' => 5000, 'split_mode' => 'manual', 'expense_date' => '2026-11-20']);
    $villaExpense->chargeManually([$villa->id => 5000]);
    $owner->contract()->create(['type' => 'yearly', 'starts_on' => '2026-01-10', 'renews_on' => '2027-01-10']);

    $building = Property::query()->buildings()->orderByDesc('id')->firstOrFail();
    $apartment = $owner->properties()->where('building_id', $building->id)->firstOrFail();

    return ['owner' => $owner, 'building' => $building, 'apartment' => $apartment, 'villa' => $villa, 'expense' => $building->expenses()->firstOrFail(), 'service' => $service];
}

/** Someone responsible for every building there is, with all their accounts open. */
function unionResponsibleOf(array $portfolio): User
{
    $user = User::query()->where('role', 'union_responsible')->first() ?? User::factory()->unionResponsible()->create();
    Property::query()->buildings()->update(['union_responsible_id' => $user->id, 'union_sees_accounts' => true]);

    return $user;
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
    // The names of the options (App\Support\Options) are one query on every page. The contract renewals, rent due, lease renewals and services due panels add one query or more each; rent, two. Latest payments reads client and rent payments.
    'admin home' => [fn ($admin, $p) => [$admin, route('admin.home')], 23],
    // Figures from every area, each a query or two.
    'dashboard' => [fn ($admin, $p) => [$admin, route('admin.dashboard')], 35],
    'building page' => [fn ($admin, $p) => [$admin, route('admin.buildings.show', $p['building'])], 12],
    'admin apartment page' => [fn ($admin, $p) => [$admin, route('admin.properties.show', $p['apartment'])], 14],
    'admin expense page' => [fn ($admin, $p) => [$admin, route('admin.expenses.show', $p['expense'])], 12],
    'standalone property page' => [fn ($admin, $p) => [$admin, route('admin.properties.show', $p['villa'])], 12],
    'clients list' => [fn ($admin, $p) => [$admin, route('admin.clients.index')], 12],
    // One of them: the buildings they are the owners' union responsible of.
    'client page' => [fn ($admin, $p) => [$admin, route('admin.clients.show', $p['owner'])], 15],
    'services list' => [fn ($admin, $p) => [$admin, route('admin.services.index')], 17],
    'service page' => [fn ($admin, $p) => [$admin, route('admin.services.show', $p['service'])], 14],
    'municipality fees' => [fn ($admin, $p) => [$admin, route('admin.tracking.index')], 12],
    'cleaning invoices, paid' => [fn ($admin, $p) => [$admin, route('admin.tracking.index', ['area' => 'cleaning', 'filter' => 'done'])], 12],
    'renewals and pest control' => [fn ($admin, $p) => [$admin, route('admin.tracking.index', ['area' => 'dates'])], 14],
    'petty cash' => [fn ($admin, $p) => [$admin, route('admin.petty-cash.index')], 12],
    'petty cash holder' => [fn ($admin, $p) => [$admin, route('admin.petty-cash.holder', $admin)], 12],
    'owner home' => [fn ($admin, $p) => [$p['owner'], route('client.home')], 12],
    'owner apartment page' => [fn ($admin, $p) => [$p['owner'], route('client.properties.show', $p['apartment'])], 12],
    'owners\' union portfolio' => [fn ($admin, $p) => [unionResponsibleOf($p), route('contact.home')], 12],
    'building page of its owners\' union responsible' => [fn ($admin, $p) => [unionResponsibleOf($p), route('contact.buildings.show', $p['building'])], 14],
    'expense page of the owners\' union responsible' => [fn ($admin, $p) => [unionResponsibleOf($p), route('contact.expenses.show', [$p['building'], $p['expense']])], 12],
    'admin page of an owners\' union responsible' => [fn ($admin, $p) => [$admin, route('admin.responsibles.show', unionResponsibleOf($p))], 12],
    'notifications page' => [fn ($admin, $p) => [$p['owner'], route('client.notifications.index')], 12],
]);
