<?php

use App\Enums\OptionList;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Option;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewExpense;
use App\Support\Locales;
use App\Support\Options;
use App\Support\Statement;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| A property type admins added ("Office") works like the ones the app came with: on a unit, in expense splits,
| balances and rentals under its own name ("Office 3B"); on a standalone property too; and it is offered only
| where the admin allowed it.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Beirut'));

    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->client = User::factory()->client()->create(['name' => 'Nadine Khoury', 'locale' => 'en', 'phone' => '03123456']);
    $this->other = User::factory()->client()->create(['locale' => 'ar', 'phone' => '03999888']);
    $this->building = Property::factory()->create(['name' => 'Cedar Tower']);

    $this->office = Option::add(OptionList::PropertyType, ['name_en' => 'Office', 'name_ar' => 'مكتب', 'for_standalone' => false, 'for_units' => true]);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'type' => $this->office->value, 'area' => 150]);
    $this->flat = Property::factory()->unitOf($this->building, $this->other)->create(['name' => '1A', 'area' => 100]);
    $this->flat2 = Property::factory()->unitOf($this->building, $this->other)->create(['name' => '2A', 'area' => 80]);

    $this->actingAs($this->admin);
});

function addTypedExpense(Property $building, string $amount): Expense
{
    Livewire::test('pages::admin.expense-form', ['property' => $building])
        ->set('title', 'Diesel')->set('amount', $amount)->call('save')->assertHasNoErrors();

    return Expense::latest('id')->firstOrFail();
}

/** @return array<string, int> unit number => cents */
function typedSharesOf(Expense $expense): array
{
    return $expense->charges()->with('property')->get()->sortBy('property.name')->mapWithKeys(fn ($c) => [$c->property->name => $c->amount_cents])->all();
}

// ---------------------------------------------------------------- where it can be used

test('a type is offered where the admin allowed it, and refused elsewhere by the server', function (string $use, bool $units, bool $standalone) {
    Livewire::test('pages::settings.option-list', ['list' => OptionList::PropertyType])
        ->call('add')->set('name_en', 'Shop')->set('name_ar', 'محل')->set('use', $use)->call('save')->assertHasNoErrors();
    $shop = Option::firstWhere('name_en', 'Shop');

    $unit = Livewire::test('pages::admin.property-form', ['building' => $this->building]);
    expect($unit->instance()->types()->contains('value', $shop->value))->toBe($units);
    $unit->set('type', $shop->value)->set('name', '9Z')->set('area', '50')->set('client_id', (string) $this->client->id)->call('save');
    $units ? $unit->assertHasNoErrors() : $unit->assertHasErrors('type');

    $alone = Livewire::test('pages::admin.property-form');
    expect($alone->instance()->types()->contains('value', $shop->value))->toBe($standalone);
    $alone->set('type', $shop->value)->set('name', 'Hamra shop')->set('region', 'beirut')->set('client_id', (string) $this->client->id)->call('save');
    $standalone ? $alone->assertHasNoErrors() : $alone->assertHasErrors('type');

    expect(Property::where('type', $shop->value)->count())->toBe((int) $units + (int) $standalone);
})->with(['units' => ['units', true, false], 'standalone' => ['standalone', false, true], 'both' => ['both', true, true]]);

test('today\'s types are offered as before: apartment and commercial for units, all four standalone', function () {
    $this->unit->delete();
    $this->office->delete();

    expect(Options::propertyTypes(unit: true)->pluck('value')->all())->toBe(['apartment', 'commercial'])
        ->and(Options::propertyTypes(unit: false)->pluck('value')->all())->toBe(['apartment', 'chalet', 'villa', 'commercial']);

    // Apartments stay allowed for units, where every new unit starts as one.
    $apartment = Options::find(OptionList::PropertyType, 'apartment');
    Livewire::test('pages::settings.option-list', ['list' => OptionList::PropertyType])
        ->call('edit', $apartment->id)->assertSet('use', 'both')->set('use', 'standalone')->call('save')->assertHasErrors('use')
        ->set('use', 'units')->call('save')->assertHasNoErrors();
});

test('changing where a type is used changes new choices only: units that have it keep it and can be saved', function () {
    Livewire::test('pages::settings.option-list', ['list' => OptionList::PropertyType])
        ->call('edit', $this->office->id)->assertSet('use', 'units')->set('use', 'standalone')->call('save')->assertHasNoErrors();

    Livewire::test('pages::admin.property-form', ['property' => $this->unit])->assertSet('type', $this->office->value)
        ->set('floor', '4')->call('save')->assertHasNoErrors();
    expect($this->unit->fresh())->floor->toBe(4)->label()->toBe('Office 3B');

    Livewire::test('pages::admin.property-form', ['building' => $this->building])
        ->set('type', $this->office->value)->set('name', '9Z')->set('area', '50')->set('client_id', (string) $this->client->id)
        ->call('save')->assertHasErrors('type');
});

// ---------------------------------------------------------------- its name

test('a unit is named by its type in both languages, on the pages of the admin and of its client', function () {
    expect($this->unit->label())->toBe('Office 3B')
        ->and($this->flat->label())->toBe('Apartment 1A')
        ->and(Locales::with('ar', fn () => $this->unit->label()))->toBe("مكتب \u{200E}3B");

    foreach ([route('admin.properties.show', $this->unit), route('admin.clients.show', $this->client)] as $page) {
        $this->get($page)->assertOk()->assertSee('Office 3B')->assertDontSee('Apartment 3B')->assertDontSee($this->office->value);
    }
    $this->get(route('admin.buildings.show', $this->building))->assertOk()->assertSee('Office');

    $this->actingAs($this->client);
    $this->get(route('client.home'))->assertOk()->assertSeeInOrder(['Office', '3B']);
    $this->get(route('client.properties.show', $this->unit))->assertOk()->assertSee('Office 3B');
});

// ---------------------------------------------------------------- area split

test('an expense by area is shared by area with it, and the leftover cents go to the largest unit', function () {
    // 150 + 100 + 80 = 330 m²: $100.00 = 45.454… + 30.303… + 24.242…; the cent left over goes to the office.
    $expense = addTypedExpense($this->building, '100');

    expect(typedSharesOf($expense))->toBe(['1A' => 30_30, '2A' => 24_24, '3B' => 45_46])
        ->and(array_sum(typedSharesOf($expense)))->toBe(100_00);
});

test('editing the expense splits it again by the areas it had, whatever changed since', function () {
    $expense = addTypedExpense($this->building, '100');

    $this->unit->update(['area' => 10]);
    Property::factory()->unitOf($this->building, $this->client)->create(['name' => '4C', 'type' => $this->office->value, 'area' => 500]);

    Livewire::test('pages::admin.expense-form', ['expense' => $expense->fresh()])->set('amount', '330')->call('save')->assertHasNoErrors();

    expect(typedSharesOf($expense->fresh()))->toBe(['1A' => 100_00, '2A' => 80_00, '3B' => 150_00])
        ->and($expense->fresh()->total_area)->toBe('330.00');
});

test('it can be charged by hand, alone or with others', function () {
    Livewire::test('pages::admin.expense-form', ['property' => $this->building])
        ->set('title', 'Sign')->set('split_mode', 'manual')
        ->assertSee('Office 3B')
        ->set('chosen', [(string) $this->unit->id, (string) $this->flat->id])
        ->set("amounts.{$this->unit->id}", '70.05')->set("amounts.{$this->flat->id}", '9.95')
        ->call('save')->assertHasNoErrors();

    expect(Expense::sole()->amount_cents)->toBe(80_00)
        ->and(typedSharesOf(Expense::sole()))->toBe(['1A' => 9_95, '3B' => 70_05]);
});

// ---------------------------------------------------------------- balance

test('its balance is charges minus payments, the same on every page, the statement and WhatsApp', function () {
    addTypedExpense($this->building, '330');
    Livewire::test('pages::admin.payment-form', ['property' => $this->unit])->set('amount', '40.50')->call('save')->assertHasNoErrors();

    // 150.00 − 40.50
    expect($this->unit->fresh()->balanceCents())->toBe(109_50);
    foreach ([route('admin.properties.show', $this->unit), route('admin.buildings.show', $this->building), route('admin.clients.show', $this->client)] as $page) {
        $this->get($page)->assertOk()->assertSee('$109.50');
    }
    // All units: 330.00 − 40.50.
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('$289.50');

    $statement = Statement::forClient($this->client, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));
    expect($statement->closingCents())->toBe(109_50)
        ->and(view('pdf.statement', ['statement' => $statement])->render())->toContain('Office')
        ->and(rawurldecode(WhatsApp::reminderUrl($this->unit->fresh())))->toContain('Office: 3B', '$109.50')
        ->and(rawurldecode(WhatsApp::receiptUrl(Payment::sole())))->toContain('Office: 3B', '$40.50')
        ->and(view('pdf.receipt', ['payment' => Payment::sole()])->render())->toContain('Office');

    $this->actingAs($this->client)->get(route('client.home'))->assertOk()->assertSee('$109.50');
});

test('its client\'s notifications name it, in the language they are read in', function () {
    addTypedExpense($this->building, '330');
    $saved = $this->client->notifications()->where('type', NewExpense::class)->sole()->data;

    expect($saved['params']['property'] ?? $saved['property'] ?? null)->not->toBeNull();
    $this->actingAs($this->client)->get(route('client.notifications.index'))->assertOk()->assertSee('Office 3B');
    $this->client->forceFill(['locale' => 'ar'])->save();
    $this->actingAs($this->client->fresh())->get(route('client.notifications.index'))->assertOk()->assertSee('مكتب');
});

// ---------------------------------------------------------------- rentals

test('it is rented like any unit: lease, schedule, rent payment and receipt, the tenant\'s pages, renewal', function () {
    $tenant = User::factory()->tenant()->create(['name' => 'Sami Azar', 'locale' => 'en', 'phone' => '03555444']);

    $form = Livewire::test('pages::admin.lease-form')
        ->assertSee('Office 3B')
        ->set('property_id', (string) $this->unit->id)->set('tenant_id', (string) $tenant->id)
        ->set('starts_on', '2026-01-01')->set('ends_on', '2026-12-31')->set('renews_on', '2026-12-31')
        ->set('frequency_months', '6')->set('rents', ['2400'])
        ->call('save')->assertHasNoErrors();

    $lease = Lease::sole();
    expect($lease->property->is($this->unit))->toBeTrue()
        ->and($lease->installments()->orderBy('sequence')->pluck('amount_cents')->all())->toBe([1200_00, 1200_00]);
    $this->get(route('admin.leases.show', $lease))->assertOk()->assertSee('Office 3B');
    $this->get(route('admin.rentals.index'))->assertOk()->assertSee('Office 3B');

    $payment = payRent($lease->installments()->first(), 500_00);
    expect($lease->installments()->first()->fresh()->remainingCents())->toBe(700_00)
        // The rent is the tenant's: the client's own balance does not move.
        ->and($this->unit->fresh()->balanceCents())->toBe(0)
        ->and(rawurldecode(WhatsApp::rentReceiptUrl($payment)))->toContain('Office: 3B', '$500.00')
        ->and(rawurldecode(WhatsApp::rentReminderUrl($lease->fresh())))->toContain('Office: 3B', '$700.00')
        ->and(view('pdf.receipt', ['rentPayment' => $payment])->render())->toContain('Office');

    $this->actingAs($tenant);
    $this->get(route('tenant.home'))->assertOk()->assertSeeInOrder(['Office', '3B'])->assertSee('$700.00');
    $this->get(route('tenant.leases.show', $lease))->assertOk()->assertSee('Office 3B');

    $this->actingAs($this->admin);
    Livewire::test('pages::admin.lease-form', ['renewing' => $lease])->assertSee('Office 3B')->assertSet('rents', ['2400.00'])->call('save')->assertHasNoErrors();
    expect(Lease::where('previous_lease_id', $lease->id)->sole())->property_id->toBe($this->unit->id)
        ->and($lease->fresh()->status())->toBe('renewed');
});

// ---------------------------------------------------------------- standalone

test('on a standalone property an added type behaves like a villa', function () {
    $this->office->update(['for_standalone' => true, 'plural_en' => 'Offices']);
    $alone = Property::factory()->standalone($this->client)->create(['name' => 'Hamra office', 'type' => $this->office->value, 'region' => 'beirut']);

    expect(typedSharesOf(addTypedExpense($alone, '25')))->toBe(['Hamra office' => 25_00])
        ->and($alone->fresh())->isStandalone()->toBeTrue()->balanceCents()->toBe(25_00)->label()->toBe('Hamra office');

    // The home filter has its plural, and finds it.
    $this->get(route('admin.home'))->assertOk()->assertSee('Offices');
    $this->get(route('admin.home', ['type' => $this->office->value]))->assertOk()->assertSee('Hamra office')->assertDontSee('data-test="building-card"', false);
});
