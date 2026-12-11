<?php

use App\Enums\ContractType;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Property;
use App\Models\User;
use App\Notifications\ContractRenewal;
use App\Notifications\NewExpense;
use App\Support\WhatsApp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create(['name' => 'Nadine Khoury', 'phone' => '03111222', 'locale' => 'en']);
    $this->villa = Property::factory()->standalone($this->client)->create(['name' => 'Villa Faqra']);
    $this->actingAs($this->admin);
});

test('a new client gets a yearly contract; the renewal date defaults to a year after the start', function () {
    Livewire::test('pages::admin.client-form')
        ->assertSet('contract_type', 'yearly')
        ->assertSet('starts_on', '2026-12-11')
        ->assertSet('renews_on', '2027-12-11')
        ->set('starts_on', '2026-03-01')
        ->assertSet('renews_on', '2027-03-01')
        ->set('name', 'Rami Haddad')
        ->set('phone', '71 555 666')
        ->call('save')
        ->assertHasNoErrors();

    $rami = User::firstWhere('phone', '71555666');
    expect($rami->contract)->type->toBe(ContractType::Yearly)
        ->and($rami->contract->starts_on->toDateString())->toBe('2026-03-01')
        ->and($rami->contract->renews_on->toDateString())->toBe('2027-03-01')
        ->and($rami->contract->yearly_fee_cents)->toBeNull()
        ->and(session('setup_link.'.$rami->id))->not->toBeNull();
});

test('a one-time contract has no renewal date; a yearly one must renew after it starts', function () {
    Livewire::test('pages::admin.client-form', ['client' => $this->client])
        ->set('contract_type', 'one_time')
        ->set('renews_on', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->client->fresh()->contract)->type->toBe(ContractType::OneTime)->renews_on->toBeNull();

    Livewire::test('pages::admin.client-form', ['client' => $this->client])
        ->set('contract_type', 'yearly')
        ->set('starts_on', '2026-06-01')
        ->set('renews_on', '2026-05-01')
        ->call('save')
        ->assertHasErrors(['renews_on']);
});

test('a yearly fee is charged to the chosen property once, dated on the start date', function () {
    Notification::fake();

    $form = fn () => Livewire::test('pages::admin.client-form', ['client' => $this->client])
        ->set('starts_on', '2026-01-15')
        ->set('renews_on', '2027-01-15')
        ->set('yearly_fee', '600');

    $form()->call('save')->assertHasErrors(['fee_property_id']);
    $form()->set('fee_property_id', (string) $this->villa->id)->call('save')->assertHasNoErrors();
    // Saving again does not charge the same year twice.
    Livewire::test('pages::admin.client-form', ['client' => $this->client->fresh()])
        ->assertSet('yearly_fee', '600.00')
        ->call('save')->assertHasNoErrors();

    $fee = Expense::sole();
    expect($fee->contract_id)->toBe($this->client->fresh()->contract->id)
        ->and($fee->isYearlyFee())->toBeTrue()
        ->and($fee->expense_date->toDateString())->toBe('2026-01-15')
        ->and($fee->displayTitle())->toBe('Yearly fee 2026 – 2027')
        ->and($fee->charges()->pluck('amount_cents', 'property_id')->all())->toBe([$this->villa->id => 60000])
        ->and($this->villa->balanceCents())->toBe(60000);
    Notification::assertSentTo($this->client, NewExpense::class);

    // Only the client's own properties can carry the fee.
    $someoneElses = Property::factory()->standalone(User::factory()->client()->create())->create();
    Livewire::test('pages::admin.client-form', ['client' => $this->client->fresh()])
        ->set('fee_property_id', (string) $someoneElses->id)
        ->call('save')
        ->assertHasErrors(['fee_property_id']);
});

test('"Renewed" charges the next year on the renewal date and moves the date one year on', function () {
    Notification::fake();
    $contract = Contract::create(['client_id' => $this->client->id, 'type' => 'yearly', 'starts_on' => '2026-01-01', 'renews_on' => '2026-12-31', 'yearly_fee_cents' => 50000, 'fee_property_id' => $this->villa->id]);

    $this->get(route('admin.clients.show', $this->client))->assertOk()
        ->assertSee('data-test="renewed"', false)->assertSee('data-test="renewal-reminder"', false);

    Livewire::test('pages::admin.client', ['client' => $this->client])->call('renew')->assertHasNoErrors();

    $contract->refresh();
    $fee = Expense::sole();
    expect($contract->renews_on->toDateString())->toBe('2027-12-31')
        ->and($fee->expense_date->toDateString())->toBe('2026-12-31')
        ->and($fee->amount_cents)->toBe(50000)
        ->and($this->villa->balanceCents())->toBe(50000);
});

test('renewals due within 30 days show on the admin home, in the Renewal due filter and with a WhatsApp reminder', function () {
    $due = Contract::create(['client_id' => $this->client->id, 'type' => 'yearly', 'starts_on' => '2026-01-01', 'renews_on' => '2027-01-05']);
    $later = User::factory()->client()->create(['name' => 'Karim Fares']);
    Contract::create(['client_id' => $later->id, 'type' => 'yearly', 'starts_on' => '2026-06-01', 'renews_on' => '2027-06-01']);

    $this->get(route('admin.home'))->assertOk()
        ->assertSee('data-test="renewals"', false)->assertSee('Nadine Khoury')->assertDontSee('Karim Fares');

    $names = Livewire::withQueryParams(['filter' => 'renewal'])->test('pages::admin.clients')->instance()->owners->pluck('name')->all();
    expect($names)->toBe(['Nadine Khoury'])
        ->and(rawurldecode(WhatsApp::renewalUrl($due)))->toStartWith('https://wa.me/9613111222?text=')->toContain('5 January 2027');
});

test('the client is notified once, 30 days before renewal, and again after a new renewal date', function () {
    Notification::fake();
    // Today is 11 December 2026: 5 January is within 30 days, 1 February is not.
    $contract = Contract::create(['client_id' => $this->client->id, 'type' => 'yearly', 'starts_on' => '2026-01-05', 'renews_on' => '2027-01-05', 'yearly_fee_cents' => 30000, 'fee_property_id' => $this->villa->id]);
    $notYet = User::factory()->client()->create();
    Contract::create(['client_id' => $notYet->id, 'type' => 'yearly', 'starts_on' => '2026-02-01', 'renews_on' => '2027-02-01']);
    $oneTime = User::factory()->client()->create();
    Contract::create(['client_id' => $oneTime->id, 'type' => 'one_time', 'starts_on' => '2026-01-01']);

    $this->artisan('notifications:contract-renewals')->assertSuccessful();
    $this->artisan('notifications:contract-renewals')->assertSuccessful();

    Notification::assertSentToTimes($this->client, ContractRenewal::class, 1);
    Notification::assertNothingSentTo($notYet);
    Notification::assertNothingSentTo($oneTime);

    $contract->renew();
    $this->travelTo(Carbon::parse('2027-12-25 10:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:contract-renewals')->assertSuccessful();

    Notification::assertSentToTimes($this->client, ContractRenewal::class, 2);
});

test('the renewal notice reads in the client\'s language and opens their home', function () {
    Contract::create(['client_id' => $this->client->id, 'type' => 'yearly', 'starts_on' => '2026-01-05', 'renews_on' => '2027-01-05', 'yearly_fee_cents' => 30000, 'fee_property_id' => $this->villa->id]);

    $this->artisan('notifications:contract-renewals')->assertSuccessful();

    $this->actingAs($this->client)->get(route('client.notifications.index'))->assertOk()
        ->assertSee('Your yearly contract renews on 5 January 2027. Yearly fee: $300.00');

    $this->client->update(['locale' => 'ar']);
    $this->get(route('client.notifications.index'))->assertSee('يتجدّد عقدك السنوي بتاريخ');
});

test('a contract is not shown to anyone but the admin', function () {
    Contract::create(['client_id' => $this->client->id, 'type' => 'yearly', 'starts_on' => '2026-01-20', 'renews_on' => '2027-01-20']);

    $this->actingAs($this->client);
    $this->get(route('admin.clients.show', $this->client))->assertForbidden();
    Livewire::test('pages::admin.client', ['client' => $this->client])->assertForbidden();
});
