<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Support\AdminSummary;
use App\Support\Money;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['locale' => null]);

    $this->cedar = Property::factory()->create(['name' => 'Cedar Tower']);
    $this->olive = Property::factory()->create(['name' => 'Olive Court']);
    $this->pine = Property::factory()->create(['name' => 'Pine House']);
});

/** An apartment charged $charged cents, that paid $paid cents on $paidOn. */
function apartmentOwing(Property $building, string $number, int $charged, int $paid = 0, string $paidOn = '2026-11-15'): Property
{
    $apt = Property::create(['type' => 'apartment', 'building_id' => $building->id, 'name' => $number, 'area' => 100]);

    $expense = Expense::create(['property_id' => $building->id, 'title' => 'Diesel '.$number, 'amount_cents' => $charged, 'expense_date' => '2026-11-01']);
    Charge::create(['expense_id' => $expense->id, 'property_id' => $apt->id, 'amount_cents' => $charged]);

    if ($paid > 0) {
        Payment::create(['property_id' => $apt->id, 'amount_cents' => $paid, 'payment_date' => $paidOn, 'method' => 'cash']);
    }

    return $apt;
}

function paidOn(string $date, int $cents): void
{
    $apt = Property::create(['type' => 'apartment', 'building_id' => Property::factory()->create()->id, 'name' => 'P'.Payment::count(), 'area' => 50]);
    Payment::create(['property_id' => $apt->id, 'amount_cents' => $cents, 'payment_date' => $date, 'method' => 'cash']);
}

test('outstanding adds up what apartments owe, and a credit does not lower it', function () {
    apartmentOwing($this->cedar, 'A1', 12000);              // owes $120.00
    apartmentOwing($this->cedar, 'A2', 10000, 4950);        // owes $50.50
    apartmentOwing($this->cedar, 'A3', 1000, 3000);         // $20.00 credit
    apartmentOwing($this->olive, 'B1', 5000, 5000);         // settled
    apartmentOwing($this->pine, 'C1', 1000);                // owes $10.00

    $summary = AdminSummary::make();

    expect($summary->outstandingCents)->toBe(18050)
        ->and($summary->propertiesOwing)->toBe(3)
        ->and($summary->propertiesTotal)->toBe(5)
        ->and($summary->dueFor($this->cedar->id))->toBe(17050)
        ->and($summary->dueFor($this->olive->id))->toBe(0)
        ->and($summary->dueFor($this->pine->id))->toBe(1000);
});

test('with no apartments every figure is zero', function () {
    $summary = AdminSummary::make();

    expect($summary->outstandingCents)->toBe(0)
        ->and($summary->collectedThisMonthCents)->toBe(0)
        ->and($summary->propertiesOwing)->toBe(0)
        ->and($summary->propertiesTotal)->toBe(0);
});

test('collected this month counts only payments dated in the current month', function () {
    $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'UTC'));

    paidOn('2026-11-30', 100);
    paidOn('2026-12-01', 2000);
    paidOn('2026-12-07', 300);
    paidOn('2026-12-31', 40);
    paidOn('2027-01-01', 5);

    $summary = AdminSummary::make();

    expect($summary->collectedThisMonthCents)->toBe(2340)
        ->and($summary->month->toDateString())->toBe('2026-12-01');
});

test('the month turns at midnight in Beirut, not in UTC', function () {
    paidOn('2026-11-30', 700);
    paidOn('2026-12-01', 900);

    // 21:30 UTC on 30 November is 23:30 in Beirut: still November.
    $this->travelTo(Carbon::parse('2026-11-30 21:30:00', 'UTC'));
    expect(AdminSummary::make()->collectedThisMonthCents)->toBe(700);

    // 22:30 UTC on 30 November is 00:30 on 1 December in Beirut: December has begun.
    $this->travelTo(Carbon::parse('2026-11-30 22:30:00', 'UTC'));
    $summary = AdminSummary::make();
    expect($summary->collectedThisMonthCents)->toBe(900)
        ->and($summary->month->format('Y-m'))->toBe('2026-12');
});

test('admin home shows the summary and each building’s status', function () {
    $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'UTC'));

    apartmentOwing($this->cedar, 'A1', 12000);
    apartmentOwing($this->cedar, 'A2', 10000, 4950, '2026-12-03');
    apartmentOwing($this->olive, 'B1', 5000, 5000, '2026-12-05');
    apartmentOwing($this->pine, 'C1', 1000);
    apartmentOwing($this->pine, 'C2', 1000, 1000, '2026-11-20');

    $this->actingAs($this->admin)
        ->get(route('admin.home'))
        ->assertOk()
        ->assertSeeInOrder([
            'Outstanding across properties', '$180.50',
            'Collected in December', '$99.50',
            'Properties owing', '3 of 5',
        ])
        ->assertSeeInOrder([
            'Cedar Tower', '2 units', '$170.50', 'due',
            'Olive Court', '1 unit', 'All settled',
            'Pine House', '2 units', '$10', 'due',
        ]);
});

test('the summary month is written with the Lebanese month names in Arabic', function () {
    $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'UTC'));
    $this->admin->update(['locale' => 'ar']);

    $this->actingAs($this->admin)
        ->get(route('admin.home'))
        ->assertOk()
        ->assertSee('كانون الأول')
        ->assertDontSee('ديسمبر');
});

test('compact amounts drop .00 but keep other cents', function () {
    expect(Money::compact(74000))->toBe('$740')
        ->and(Money::compact(74050))->toBe('$740.50')
        ->and(Money::compact(0))->toBe('$0')
        ->and(Money::split(124050))->toBe(['$1,240', '.50']);
});
