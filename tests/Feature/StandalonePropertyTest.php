<?php

use App\Enums\PropertyType;
use App\Enums\Region;
use App\Enums\SplitMode;
use App\Models\Expense;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewExpense;
use App\Support\Locales;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create(['name' => 'Nadine Khoury', 'locale' => 'en']);
    $this->actingAs($this->admin);
});

test('the admin adds a standalone villa for an existing client, with its region and cadastral number', function () {
    Livewire::withQueryParams(['type' => 'villa', 'client' => (string) $this->client->id])
        ->test('pages::admin.property-form')
        ->assertSet('type', 'villa')
        ->assertSet('client_id', (string) $this->client->id)
        ->set('name', 'Villa Faqra')
        ->set('region', 'keserwan')
        ->set('location', 'Faqra Club Road')
        ->set('cadastral_plot', '512')
        ->set('cadastral_section', '3')
        ->set('cadastral_block', 'A')
        ->set('area', '420')
        ->call('save')
        ->assertHasNoErrors();

    $villa = Property::firstWhere('name', 'Villa Faqra');
    expect($villa)->type->toBe(PropertyType::Villa)->region->toBe(Region::Keserwan)->building_id->toBeNull()
        ->owner_id->toBe($this->client->id)->area->toBe('420.00')
        ->and($villa->isStandalone())->toBeTrue()
        ->and($villa->cadastralNumber())->toBe('Plot 512 · Section 3 · Block A');

    $this->get(route('admin.properties.show', $villa))->assertOk()
        ->assertSee('Villa Faqra')->assertSee('Keserwan')->assertSee('Faqra Club Road')->assertSee('Plot 512')
        ->assertSee('data-test="add-expense"', false);
    $this->get(route('admin.home'))->assertSee('Villa Faqra');
    $this->get(route('admin.home', ['type' => 'villa']))->assertSee('Villa Faqra');
    $this->get(route('admin.home', ['type' => 'building']))->assertDontSee('Villa Faqra');
});

test('a standalone property needs a region and a client; its area is optional', function () {
    Livewire::withQueryParams(['type' => 'chalet'])
        ->test('pages::admin.property-form')
        ->set('name', 'Chalet')
        ->set('clientMode', 'existing')
        ->call('save')
        ->assertHasErrors(['region', 'client_id'])
        ->assertHasNoErrors(['area']);
});

test('an expense on a standalone property charges it the whole amount, and its client sees it without an area split', function () {
    Notification::fake();
    $villa = Property::factory()->standalone($this->client)->create(['name' => 'Villa Faqra']);

    Livewire::test('pages::admin.expense-form', ['property' => $villa])
        ->assertSee('The whole amount is charged to Villa Faqra.')
        ->set('title', 'Pool cleaning')
        ->set('amount', '95')
        ->call('save')
        ->assertHasNoErrors();

    $expense = Expense::sole();
    expect($expense->split_mode)->toBe(SplitMode::Manual)
        ->and($expense->property_id)->toBe($villa->id)
        ->and($expense->isDirect())->toBeTrue()
        ->and($expense->charges()->pluck('amount_cents', 'property_id')->all())->toBe([$villa->id => 9500])
        ->and($villa->balanceCents())->toBe(9500);

    Notification::assertSentTo($this->client, NewExpense::class, function (NewExpense $n) {
        return Locales::with('en', fn () => NewExpense::render($n->toArray($this->client)['params'])) === 'New expense: Pool cleaning, your share $95.00 for Villa Faqra';
    });

    $this->get(route('admin.expenses.show', $expense))->assertOk()->assertSee('Charged in full')->assertDontSee('by area');

    $this->actingAs($this->client)->get(route('client.expenses.show', [$villa, $expense]))->assertOk()
        ->assertSee('Pool cleaning')->assertSee('$95.00')->assertDontSee('Building total')->assertDontSee('m²');
    $this->get(route('client.home'))->assertSee('Villa Faqra')->assertSee('Villa');
});

test('payments on a standalone property count in its balance; a building takes no payment', function () {
    $villa = Property::factory()->standalone($this->client)->create();
    $building = Property::factory()->create();

    Livewire::test('pages::admin.payment-form', ['property' => $villa])
        ->set('amount', '40')
        ->call('save')
        ->assertHasNoErrors();

    expect($villa->balanceCents())->toBe(-4000);

    $this->get(route('admin.payments.create', $building))->assertForbidden();
});

test('a unit cannot take an expense of its own: its building\'s expenses are split', function () {
    $building = Property::factory()->create();
    $unit = Property::factory()->unitOf($building, $this->client)->create();

    $this->get(route('admin.expenses.create', $unit))->assertNotFound();
});

test('a client sees only their own standalone property', function () {
    $villa = Property::factory()->standalone($this->client)->create();
    $other = User::factory()->client()->create();

    $this->actingAs($other)->get(route('client.properties.show', $villa))->assertNotFound();
    $this->actingAs($this->client)->get(route('client.properties.show', $villa))->assertOk();
});
