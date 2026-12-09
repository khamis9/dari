<?php

use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Support\AdminSummary;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
| Money is integer cents end to end, every change is atomic, and the ledger always adds up:
| balance = charges - payments for every apartment, and every building's total matches its expenses.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

/** Every apartment, expense and building adds up exactly, and every amount is an integer. */
function assertLedgerAddsUp(): void
{
    foreach (Expense::all() as $expense) {
        $charges = DB::table('charges')->where('expense_id', $expense->id)->pluck('amount_cents');

        expect($charges)->not->toBeEmpty()
            ->and($charges->every(fn ($cents) => is_int($cents) && $cents >= 0))->toBeTrue()
            ->and($charges->sum())->toBe($expense->amount_cents);
    }

    $apartments = Apartment::withSum('charges', 'amount_cents')->withSum('payments', 'amount_cents')->get();
    $balances = [];

    foreach ($apartments as $apartment) {
        $charged = (int) DB::table('charges')->where('apartment_id', $apartment->id)->sum('amount_cents');
        $paid = (int) DB::table('payments')->where('apartment_id', $apartment->id)->sum('amount_cents');

        // The eager-loaded balance (lists), the lazy one (detail pages) and a plain SQL sum agree.
        expect($apartment->balanceCents())->toBeInt()->toBe($charged - $paid)
            ->and(Apartment::find($apartment->id)->balanceCents())->toBe($charged - $paid);

        $balances[$apartment->building_id][] = $charged - $paid;
    }

    foreach (Building::all() as $building) {
        $expenses = (int) Expense::where('building_id', $building->id)->sum('amount_cents');
        $payments = (int) Payment::whereIn('apartment_id', Apartment::where('building_id', $building->id)->select('id'))->sum('amount_cents');

        expect(array_sum($balances[$building->id] ?? []))->toBe($expenses - $payments);
    }

    $summary = AdminSummary::make();
    $all = array_merge(...array_values($balances ?: [[]]));
    expect($summary->outstandingCents)->toBe(array_sum(array_filter($all, fn (int $b) => $b > 0)))
        ->and($summary->apartmentsOwing)->toBe(count(array_filter($all, fn (int $b) => $b > 0)))
        ->and($summary->apartmentsTotal)->toBe(count($all));

    // Nothing points at a row that is gone.
    expect(DB::table('charges')->whereNotIn('expense_id', DB::table('expenses')->select('id'))->count())->toBe(0)
        ->and(DB::table('charges')->whereNotIn('apartment_id', DB::table('apartments')->select('id'))->count())->toBe(0)
        ->and(DB::table('payments')->whereNotIn('apartment_id', DB::table('apartments')->select('id'))->count())->toBe(0);
}

function randomCents(int $min, int $max): string
{
    return Money::toInput(mt_rand($min, $max));
}

test('many random expenses, edits, deletes and payments always add up exactly', function (int $seed) {
    mt_srand($seed);

    $buildings = collect(range(1, 3))->map(fn () => Building::factory()->create());
    $owners = User::factory()->owner()->count(4)->create();

    foreach ($buildings as $building) {
        foreach (range(1, mt_rand(1, 7)) as $n) {
            // Areas with 0, 1 or 2 decimals, from a studio to a penthouse.
            $area = Apartment::unitsToArea(mt_rand(1, 3) === 1 ? mt_rand(20, 400) * 100 : mt_rand(1500, 40000));
            Apartment::create(['building_id' => $building->id, 'number' => "{$n}", 'area' => $area, 'owner_id' => $owners->random()->id]);
        }
    }

    for ($step = 0; $step < 70; $step++) {
        $expenses = Expense::all();
        $payments = Payment::all();

        match (true) {
            $step < 10 || mt_rand(1, 10) <= 3 => Livewire::test('pages::admin.expense-form', ['building' => $buildings->random()->fresh()])
                ->set('title', "Expense {$step}")
                ->set('amount', randomCents(100, 2_500_000))
                ->call('save')->assertHasNoErrors(),

            mt_rand(1, 10) <= 3 => Livewire::test('pages::admin.payment-form', ['apartment' => Apartment::all()->random()->fresh()])
                ->set('amount', randomCents(1, 300_000))
                ->call('save')->assertHasNoErrors(),

            mt_rand(1, 4) === 1 && $expenses->isNotEmpty() => Livewire::test('pages::admin.expense-form', ['expense' => $expenses->random()->fresh()])
                ->set('amount', randomCents(100, 2_500_000))
                ->call('save')->assertHasNoErrors(),

            mt_rand(1, 4) === 1 && $expenses->count() > 3 => Livewire::test('pages::admin.expense-form', ['expense' => $expenses->random()->fresh()])
                ->call('delete'),

            mt_rand(1, 3) === 1 && $payments->isNotEmpty() => Livewire::test('pages::admin.payment-form', ['payment' => $payments->random()->fresh()])
                ->set('amount', randomCents(1, 300_000))
                ->call('save')->assertHasNoErrors(),

            $payments->isNotEmpty() => Livewire::test('pages::admin.payment-form', ['payment' => $payments->random()->fresh()])
                ->call('delete'),

            default => null,
        };
    }

    // The random walk may have deleted every payment: make sure at least one exists.
    if (Payment::count() === 0) {
        Livewire::test('pages::admin.payment-form', ['apartment' => Apartment::all()->random()->fresh()])
            ->set('amount', randomCents(1, 300_000))
            ->call('save')->assertHasNoErrors();
    }

    expect(Expense::count())->toBeGreaterThan(3)->and(Payment::count())->toBeGreaterThan(0);

    assertLedgerAddsUp();
})->with([7, 42, 2026]);

test('editing an apartment\'s area does not change past charges (snapshot)', function () {
    $building = Building::factory()->create();
    $a = Apartment::create(['building_id' => $building->id, 'number' => 'A', 'area' => '100.50', 'owner_id' => User::factory()->owner()->create()->id]);
    Apartment::create(['building_id' => $building->id, 'number' => 'B', 'area' => '200', 'owner_id' => User::factory()->owner()->create()->id]);

    Livewire::test('pages::admin.expense-form', ['building' => $building])
        ->set('title', 'Diesel')->set('amount', '300.50')->call('save')->assertHasNoErrors();
    $expense = Expense::firstOrFail();
    $before = $expense->charges()->orderBy('id')->get(['apartment_id', 'amount_cents', 'area'])->toArray();

    Livewire::test('pages::admin.apartment-form', ['apartment' => $a])
        ->set('area', '150')->call('save')->assertHasNoErrors();

    expect($a->fresh()->area)->toBe('150.00')
        ->and($expense->charges()->orderBy('id')->get(['apartment_id', 'amount_cents', 'area'])->toArray())->toBe($before)
        ->and($expense->fresh()->total_area)->toBe('300.50')
        ->and($a->fresh()->balanceCents())->toBe(100_50);

    // A new expense uses the new area.
    Livewire::test('pages::admin.expense-form', ['building' => $building])
        ->set('title', 'Water')->set('amount', '350')->call('save')->assertHasNoErrors();

    expect(Expense::latest('id')->first()->charges()->where('apartment_id', $a->id)->value('amount_cents'))->toBe(150_00);
});

test('area math uses no floats: hundredths of a m2 in, decimal strings out', function () {
    expect(Apartment::areaUnits('120.5'))->toBe(12050)
        ->and(Apartment::areaUnits('120.05'))->toBe(12005)
        ->and(Apartment::areaUnits(95))->toBe(9500)
        ->and(Apartment::areaUnits(0.29))->toBe(29)
        ->and(Apartment::unitsToArea(12005))->toBe('120.05')
        ->and(Apartment::unitsToArea(7))->toBe('0.07')
        // 0.1 + 0.2 in floats is 0.30000000000000004; in units it is exactly 30.
        ->and(Expense::split(30, ['1' => '0.1', '2' => '0.2']))->toBe([1 => 10, 2 => 20]);
});

test('an expense that cannot be split leaves nothing behind (one transaction)', function () {
    $building = Building::factory()->create();
    foreach (['A', 'B', 'C', 'D'] as $n) {
        Apartment::create(['building_id' => $building->id, 'number' => $n, 'area' => 50]);
    }

    // $0.02 over 4 equal apartments: each rounds up to 1 cent, 4 > 2.
    Livewire::test('pages::admin.expense-form', ['building' => $building])
        ->set('title', 'Tiny')->set('amount', '0.02')->call('save')->assertHasErrors(['amount']);

    expect(Expense::count())->toBe(0)->and(Charge::count())->toBe(0);
});

test('a failed edit keeps the old expense and its charges', function () {
    $building = Building::factory()->create();
    foreach (['A', 'B', 'C', 'D'] as $n) {
        Apartment::create(['building_id' => $building->id, 'number' => $n, 'area' => 50]);
    }
    Livewire::test('pages::admin.expense-form', ['building' => $building])
        ->set('title', 'Diesel')->set('amount', '100')->call('save')->assertHasNoErrors();
    $expense = Expense::firstOrFail();

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])
        ->set('amount', '0.02')->call('save')->assertHasErrors(['amount']);

    expect($expense->fresh()->amount_cents)->toBe(100_00)
        ->and($expense->charges()->sum('amount_cents'))->toBe(100_00)
        ->and($expense->charges()->count())->toBe(4);
});

test('amounts are stored as integers in every money column', function () {
    $building = Building::factory()->create();
    $apartment = Apartment::create(['building_id' => $building->id, 'number' => 'A', 'area' => 80]);

    Livewire::test('pages::admin.expense-form', ['building' => $building])
        ->set('title', 'Diesel')->set('amount', '١٢٥٫٥٠')->call('save')->assertHasNoErrors();
    Livewire::test('pages::admin.payment-form', ['apartment' => $apartment])
        ->set('amount', '$0.10')->call('save')->assertHasNoErrors();

    expect(DB::table('expenses')->value('amount_cents'))->toBe(125_50)
        ->and(DB::table('charges')->value('amount_cents'))->toBe(125_50)
        ->and(DB::table('payments')->value('amount_cents'))->toBe(10)
        ->and($apartment->balanceCents())->toBe(125_40);
});

// ---- Data integrity: delete behaviour ----

test('deleting an expense deletes its charges and its notifications, nothing else', function () {
    $building = Building::factory()->create();
    $owner = User::factory()->owner()->create();
    Apartment::create(['building_id' => $building->id, 'number' => 'A', 'area' => 80, 'owner_id' => $owner->id]);

    foreach (['Diesel', 'Water'] as $title) {
        Livewire::test('pages::admin.expense-form', ['building' => $building])
            ->set('title', $title)->set('amount', '100')->call('save')->assertHasNoErrors();
    }
    [$diesel, $water] = [Expense::where('title', 'Diesel')->firstOrFail(), Expense::where('title', 'Water')->firstOrFail()];
    expect($owner->notifications()->count())->toBe(2);

    Livewire::test('pages::admin.expense-form', ['expense' => $diesel])->call('delete');

    expect(Expense::pluck('id')->all())->toBe([$water->id])
        ->and(Charge::pluck('expense_id')->all())->toBe([$water->id])
        ->and($owner->notifications()->get()->pluck('data.expense_id')->all())->toBe([$water->id]);
});

test('deleting an announcement deletes its notifications', function () {
    $building = Building::factory()->create();
    $owner = User::factory()->owner()->create();
    Apartment::create(['building_id' => $building->id, 'number' => 'A', 'area' => 80, 'owner_id' => $owner->id]);
    $keep = Announcement::create(['building_id' => $building->id, 'title' => 'Keep', 'body' => 'x', 'announcement_date' => '2026-12-01']);
    $gone = Announcement::create(['building_id' => $building->id, 'title' => 'Gone', 'body' => 'x', 'announcement_date' => '2026-12-01']);
    NewAnnouncement::sendFor($keep);
    NewAnnouncement::sendFor($gone);

    Livewire::test('pages::admin.announcement-form', ['announcement' => $gone])->call('delete');

    expect($owner->notifications()->get()->pluck('data.params.title')->all())->toBe(['Keep']);
});

test('deleting a user deletes their notifications and push subscriptions', function () {
    $building = Building::factory()->create();
    $owner = User::factory()->owner()->create();
    $other = User::factory()->owner()->create();
    Apartment::create(['building_id' => $building->id, 'number' => 'A', 'area' => 80, 'owner_id' => $owner->id]);
    Apartment::create(['building_id' => $building->id, 'number' => 'B', 'area' => 80, 'owner_id' => $other->id]);
    NewAnnouncement::sendFor(Announcement::create(['building_id' => $building->id, 'title' => 'T', 'body' => 'x', 'announcement_date' => '2026-12-01']));
    $owner->updatePushSubscription('https://push.example.com/owner', 'k', 'a');
    $other->updatePushSubscription('https://push.example.com/other', 'k', 'a');

    $owner->delete();

    expect(DB::table('notifications')->where('notifiable_id', $owner->id)->count())->toBe(0)
        ->and(DB::table('push_subscriptions')->where('subscribable_id', $owner->id)->count())->toBe(0)
        ->and($other->notifications()->count())->toBe(1)
        ->and($other->pushSubscriptions()->count())->toBe(1)
        // The apartment stays, without an owner.
        ->and(Apartment::where('number', 'A')->value('owner_id'))->toBeNull();
});

test('the database refuses to orphan money: apartments with charges or payments cannot be deleted', function () {
    $building = Building::factory()->create();
    $apartment = Apartment::create(['building_id' => $building->id, 'number' => 'A', 'area' => 80]);
    Payment::create(['apartment_id' => $apartment->id, 'amount_cents' => 100, 'payment_date' => '2026-12-01', 'method' => 'cash']);

    expect(fn () => DB::table('apartments')->where('id', $apartment->id)->delete())->toThrow(QueryException::class);

    // Deleting an expense row cascades to its charges at the database level too.
    $expense = Expense::create(['building_id' => $building->id, 'title' => 'T', 'amount_cents' => 500, 'expense_date' => '2026-12-01']);
    $expense->recalculateCharges();
    DB::table('expenses')->where('id', $expense->id)->delete();
    expect(Charge::count())->toBe(0);
});

test('foreign keys and filtered columns are indexed', function (string $table, array $columns) {
    expect(Schema::hasIndex($table, $columns))->toBeTrue();
})->with([
    ['apartments', ['building_id', 'number']],
    ['apartments', ['owner_id']],
    ['charges', ['expense_id', 'apartment_id']],
    ['charges', ['apartment_id']],
    ['expenses', ['building_id', 'expense_date']],
    ['payments', ['apartment_id', 'payment_date']],
    ['payments', ['payment_date']],
    ['announcements', ['building_id', 'announcement_date']],
    ['notifications', ['notifiable_type', 'notifiable_id', 'read_at']],
    ['users', ['role']],
]);
