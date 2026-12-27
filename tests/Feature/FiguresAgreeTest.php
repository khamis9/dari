<?php

use App\Models\Expense;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Support\Money;
use App\Support\Statement;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| The same label gives the same number on every page, and a total equals the rows under it. The clock is the
| evening of 31 December in Beirut unless a test moves it.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-31 23:30', 'Asia/Beirut'));

    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->client = User::factory()->client()->create(['locale' => 'en', 'name' => 'Ann Client']);
    $this->tenant = User::factory()->tenant()->create(['locale' => 'en', 'name' => 'Tim Tenant']);
    $this->building = Property::factory()->create(['name' => 'Hand Tower']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => 'U1', 'area' => 100]);
    $this->villa = Property::create(['type' => 'villa', 'name' => 'Villa V', 'owner_id' => $this->client->id]);
});

function chargeFigure(Property $property, int $cents, string $date, string $title = 'Work'): Expense
{
    $expense = Expense::create(['property_id' => $property->building_id ?? $property->id, 'title' => $title, 'amount_cents' => $cents, 'split_mode' => 'manual', 'expense_date' => $date]);
    $expense->chargeManually([$property->id => $cents]);

    return $expense;
}

function payFigure(Property $property, int $cents, string $date): Payment
{
    return Payment::create(['property_id' => $property->id, 'amount_cents' => $cents, 'payment_date' => $date, 'method' => 'cash']);
}

/** The page's text, tags removed. */
function figureText(string $html): string
{
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
}

test('"Collected in <month>" is client payments and rent, the same on the home and the dashboard', function () {
    payFigure($this->unit, 32550, '2026-12-31');
    payFigure($this->unit, 9900, '2027-01-01');
    $lease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->tenant->id]);
    payRent($lease->installments[0], 14000, '2026-12-01');
    payRent($lease->installments[1], 7700, '2026-11-30');

    $this->actingAs($this->admin);

    $home = figureText($this->get(route('admin.home'))->assertOk()->getContent());
    $dashboard = figureText($this->get(route('admin.dashboard'))->assertOk()->getContent());

    // The home shows it twice (phone and desktop), the dashboard once: the clients' part has its own label.
    expect(preg_match_all('/Collected in December \$465\.50/', $home))->toBe(2)
        ->and(substr_count($home, 'Collected in December'))->toBe(2)
        ->and(substr_count($dashboard, 'Collected in December'))->toBe(1)
        ->and($dashboard)->toContain('Collected in December $465.50')
        ->toContain('Collected from clients in December $325.50')
        ->toContain('Rent collected in December $140.00');
});

test('the home says that overdue rent is not in what properties owe', function () {
    chargeFigure($this->unit, 20000, '2026-12-01');
    $this->actingAs($this->admin);

    $this->get(route('admin.home'))->assertSee('$200.00')->assertDontSee('Plus overdue rent');

    $lease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->tenant->id, 'frequency_months' => 6]);
    payRent($lease->installments[0], 120000);
    payRent($lease->installments[1], 100000);

    $home = figureText($this->get(route('admin.home'))->getContent());
    $dashboard = figureText($this->get(route('admin.dashboard'))->getContent());

    expect($home)->toContain('Outstanding across properties $200.00')
        ->toContain('Plus overdue rent: $200.00')
        ->and($dashboard)->toContain('Total owed $400.00')
        ->toContain('Overdue rent $200.00');
});

test('the statement closes at the balance on the page, also with an expense dated later', function () {
    chargeFigure($this->unit, 10000, '2026-12-31');
    payFigure($this->unit, 2500, '2026-12-31');
    $this->actingAs($this->admin);

    $closing = function (Property|User $subject): int {
        [$from, $to] = Statement::defaultPeriod($subject);

        return ($subject instanceof Property ? Statement::forProperty($subject, $from, $to) : Statement::forClient($subject, $from, $to))->closingCents();
    };

    // What is dated today counts, wherever the default period comes from (the card or a link without dates).
    expect($closing($this->unit))->toBe(7500)
        ->and($this->unit->fresh()->balanceCents())->toBe(7500);
    Livewire::test('account-statement', ['property' => $this->unit])->assertSet('from', '2026-01-01')->assertSet('to', '2026-12-31');
    $this->get(route('documents.statements.property', $this->unit))
        ->assertHeader('Content-Disposition', 'attachment; filename="statement-2026-01-01-2026-12-31.pdf"');

    chargeFigure($this->unit, 2000, '2027-01-31', 'Next month');
    payFigure($this->villa, 1100, '2027-01-01');

    expect($closing($this->unit))->toBe(9500)
        ->and($this->unit->fresh()->balanceCents())->toBe(9500)
        ->and($closing($this->client))->toBe(8400);
    Livewire::test('account-statement', ['property' => $this->unit])->assertSet('to', '2027-01-31');
    Livewire::test('account-statement', ['client' => $this->client])->assertSet('to', '2027-01-31');
});

test('the history and the statement show the same running balance within one day', function () {
    payFigure($this->unit, 3000, '2026-12-31');
    chargeFigure($this->unit, 10000, '2026-12-31');

    [$from, $to] = Statement::defaultPeriod($this->unit);
    $statement = Statement::forProperty($this->unit, $from, $to)->rows->pluck('balance')->all();
    $this->actingAs($this->admin);
    $history = Livewire::test('pages::admin.property', ['property' => $this->unit])->instance()->history->pluck('after')->reverse()->values()->all();

    expect($statement)->toBe([10000, 7000])->and($history)->toBe($statement);
});

test('a client\'s properties add up to their balance: a credit has its minus', function () {
    chargeFigure($this->unit, 41180, '2026-12-01');
    payFigure($this->villa, 1100, '2026-12-01');

    $html = $this->actingAs($this->admin)->get(route('admin.clients.show', $this->client))->assertOk()->getContent();

    preg_match_all('/data-test="client-property-balance">(.*?)<\/div>/s', $html, $rows);
    expect(array_map(figureText(...), $rows[1]))->toEqualCanonicalizing(['−$11.00 Credit', '$411.80'])
        ->and(figureText($html))->toContain('Net balance $400.80');
});

test('amounts can be typed with a thousands separator', function (string $typed, ?int $cents) {
    expect(Money::parse($typed))->toBe($cents);
})->with([
    ['1,500', 150000], ['1,500.50', 150050], ['1,234,567.8', 123456780], ['$1,500', 150000], ['12,500', 1250000],
    ['١٬٥٠٠', 150000], ['١٬٥٠٠٫٢٥', 150025], ['1 500', 150000],
    // A decimal comma still works: never 3 digits after it.
    ['12,50', 1250], ['12,5', 1250], ['1500,50', 150050], ['0,75', 75],
    // Not amounts.
    ['1,50,000', null], ['1,5000', null], ['0,500', null], ['1.500', null], ['1,500,00', null], ['1500,000', null], [',500', null],
]);

test('a payment typed as 1,500 is recorded as $1,500.00', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.payment-form', ['property' => $this->unit])->set('amount', '1,500')->call('save')->assertHasNoErrors();

    expect(Payment::sole()->amount_cents)->toBe(150000);
});

test('a lease is overdue for renewal from the day after its renewal date, in Beirut', function () {
    $lease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->tenant->id]);
    $this->actingAs($this->admin);

    expect($lease->daysToRenewal())->toBe(0);
    $this->get(route('admin.home'))->assertSee('Renews 31 Dec 2026');

    // 00:30 on 1 January in Beirut, still 31 December in UTC.
    $this->travelTo(Carbon::parse('2027-01-01 00:30', 'Asia/Beirut'));
    expect($lease->daysToRenewal())->toBe(-1);
    $this->get(route('admin.home'))->assertSee('Overdue since 31 Dec 2026')->assertDontSee('Renews 31 Dec 2026');
});

test('rent paid on 31 December is in the client\'s "Rent collected this year" on both pages', function () {
    $lease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->tenant->id]);
    payRent($lease->installments[0], 20000, '2026-01-01');
    payRent($lease->installments[1], 15000, '2026-12-31');
    payRent($lease->installments[2], 900, '2025-12-31');
    $this->actingAs($this->client);

    expect(figureText($this->get(route('client.home'))->getContent()))->toContain('Rent collected this year $350.00')
        ->and(figureText($this->get(route('client.properties.show', $this->villa))->getContent()))->toContain('This year $350.00');
});

test('every rent payment is listed under the client\'s total, and every payment of a building on its page', function () {
    $lease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->tenant->id, 'starts_on' => '2025-01-01', 'ends_on' => '2026-12-31'], [240000, 240000]);
    foreach ($lease->installments->take(14) as $installment) {
        payRent($installment, 10000, '2026-01-05');
    }
    foreach (range(1, 23) as $day) {
        payFigure($this->unit, 100, sprintf('2026-11-%02d', $day));
    }

    $html = $this->actingAs($this->client)->get(route('client.properties.show', $this->villa))->assertSee('$1,400.00')->assertSee('Show all 14 payments')->getContent();
    expect(substr_count($html, 'data-test="rent-collected-row"'))->toBe(14);

    $html = $this->actingAs($this->admin)->get(route('admin.buildings.show', $this->building))->getContent();
    expect(preg_match_all('/wire:key="payment-row-\d+/', $html))->toBe(23);
});

test('late rent is the same total on Rentals and on the tenant\'s page, and is not called the next payment', function () {
    $lease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->tenant->id, 'frequency_months' => 3], [100000]);
    payRent($lease->installments[0], 25000);
    payRent($lease->installments[1], 25000);
    payRent($lease->installments[2], 20000);
    $this->actingAs($this->admin);

    // $50 left of July and all of October.
    expect(figureText($this->get(route('admin.tenants.show', $this->tenant))->getContent()))->toContain('Overdue: 1 Jul 2026 · $300.00')->not->toContain('Next due')
        ->and(figureText($this->get(route('admin.rentals.index'))->getContent()))->toContain('Overdue 1 Jul 2026 · $300.00');

    payRent($lease->installments[2], 5000);
    payRent($lease->installments[3], 25000);
    $next = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'starts_on' => '2027-02-01', 'ends_on' => '2028-01-31'], [120000]);
    payRent($next->installments[0], 4000);

    expect(figureText($this->get(route('admin.tenants.show', $this->tenant))->getContent()))->toContain('Next due: 1 Feb 2027 · $60.00')
        ->and(figureText($this->get(route('admin.rentals.index', ['filter' => 'upcoming']))->getContent()))->toContain('Next due 1 Feb 2027 · $60.00');
});

test('editing the expense of a service or a maintenance request changes what it says was charged', function () {
    $service = Service::create(['property_id' => $this->villa->id, 'subtype' => 'maintenance.electrical', 'title' => 'Wiring', 'frequency' => 'on_request', 'status' => 'in_progress']);
    $item = $service->items()->create(['done_on' => '2026-12-31', 'amount_cents' => 4000]);
    $expense = $item->chargeInFull($this->villa);

    $request = new MaintenanceRequest;
    $request->forceFill(['property_id' => $this->villa->id, 'requester_id' => $this->client->id, 'category' => 'sanitary', 'priority' => 'normal', 'description' => 'Leak', 'status' => 'completed', 'cost_cents' => 6000])->save();
    $this->actingAs($this->admin);

    // Charged with another amount than the cost typed before, then edited.
    Livewire::test('pages::admin.expense-form', ['maintenanceRequest' => $request])->set('amount', '65')->call('save')->assertHasNoErrors();
    expect($request->fresh()->cost_cents)->toBe(6500);

    Livewire::test('pages::admin.expense-form', ['expense' => $request->fresh()->expense])->set('amount', '70')->call('save')->assertHasNoErrors();
    Livewire::test('pages::admin.expense-form', ['expense' => $expense])->set('amount', '44')->call('save')->assertHasNoErrors();

    expect($request->fresh()->cost_cents)->toBe(7000)
        ->and($item->fresh()->amount_cents)->toBe(4400)
        ->and(figureText($this->get(route('admin.dashboard'))->getContent()))->toContain('Cost of work done in 2026 $44.00');
});
