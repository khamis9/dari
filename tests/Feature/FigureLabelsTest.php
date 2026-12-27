<?php

use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| Which figures a label covers: rent among the latest payments, leases running today and those starting later,
| and "Net balance" only when a client has several properties.
*/
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-11 09:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create(['name' => 'Nadine Khoury']);
    $this->tenant = User::factory()->tenant()->create();
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B']);
    $this->actingAs($this->admin);
});

test('latest payments list rent payments with the client payments, marked Rent', function () {
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);
    Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 1100, 'payment_date' => '2026-12-01', 'method' => 'cash']);
    payRent($lease->installments[0], 20000, '2026-12-05');

    $component = Livewire::test('pages::admin.home')->assertSeeInOrder(['Latest payments', '5 Dec', 'Rent', '$200.00', '1 Dec', '$11.00']);

    expect($component->instance()->latestPayments->pluck('rent')->all())->toBe([true, false]);
});

test('Rentals shows the leases running today, and those starting later under Upcoming', function () {
    $running = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);
    $next = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'previous_lease_id' => $running->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);

    $list = Livewire::test('pages::admin.rentals');
    $ids = fn (string $filter) => $list->call('show', $filter)->instance()->leases->pluck('id')->all();

    // Renewed early, the old lease still runs today: it stays under Current.
    expect($ids('current'))->toBe([$running->id])
        ->and($ids('upcoming'))->toBe([$next->id])
        ->and($ids('past'))->toBe([])
        ->and($list->instance()->totals['current'])->toBe(1);
});

test('a balance over several properties is a net balance; over one it is just the balance', function () {
    $this->get(route('admin.clients.show', $this->client))->assertOk()->assertDontSee('Net balance');

    Property::factory()->standalone($this->client)->create();

    $this->get(route('admin.clients.show', $this->client))->assertOk()->assertSee('Net balance');
});
