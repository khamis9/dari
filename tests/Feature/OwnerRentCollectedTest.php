<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| The property's owner (the client) sees the rent the company collected for their property, apart from
| their balance (no commission; it never pays their expenses). Another client's rent is never shown.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-05-10 10:00:00', 'Asia/Beirut'));
    $this->owner = User::factory()->client()->create(['name' => 'Nadine Owner']);
    $this->stranger = User::factory()->client()->create();
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->owner)->create(['name' => '3B', 'area' => 120]);
    $this->strangerUnit = Property::factory()->unitOf($this->building, $this->stranger)->create(['name' => '4A', 'area' => 90]);

    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'frequency_months' => 3]);
    payRent($lease->installments[0], 60000, '2026-01-03');
    payRent($lease->installments[1], 25000, '2026-04-02');

    $strangerLease = makeLease(['property_id' => $this->strangerUnit->id, 'tenant_id' => User::factory()->tenant()->create()->id]);
    payRent($strangerLease->installments[0], 77700);
});

test('the owner sees the rent collected for their property, and their balance is untouched', function () {
    $this->actingAs($this->owner);

    $html = $this->get(route('client.properties.show', $this->unit))->assertOk()
        ->assertSee('Rent collected')
        ->assertSee('Rami Haddad')
        ->assertSee('$850.00')
        ->assertDontSee('$777.00')
        ->getContent();

    expect($html)->toContain('data-test="rent-collected"')
        ->and(substr_count($html, 'data-test="rent-collected-row"'))->toBe(2)
        ->and($this->unit->fresh()->balanceCents())->toBe(0);

    $this->get(route('client.home'))->assertOk()
        ->assertSee('Rent collected this year')
        ->assertSee('$850.00');
});

test('a property that is not rented out shows no rent section', function () {
    $other = Property::factory()->unitOf($this->building, $this->owner)->create(['name' => '5C', 'area' => 80]);
    $this->actingAs($this->owner);

    $this->get(route('client.properties.show', $other))->assertOk()->assertDontSee('Rent collected');
});
