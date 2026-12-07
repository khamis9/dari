<?php

use App\Enums\Role;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Payment;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->building = Building::factory()->create();
});

test('admin creates an apartment with a new owner', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.apartment-form', ['building' => $this->building])
        ->set('number', '3B')
        ->set('floor', '٣')
        ->set('area', '120,5')
        ->set('ownerMode', 'new')
        ->set('owner_name', 'Rami Haddad')
        ->set('owner_phone', '+961 3 123 456')
        ->set('owner_password', 'secret-pass')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.buildings.show', $this->building));

    $owner = User::firstWhere('phone', '03123456');
    expect($owner->role)->toBe(Role::Owner)
        ->and($owner->username)->toBe('owner03123456');

    $apt = $owner->apartments()->sole();
    expect($apt->number)->toBe('3B')
        ->and($apt->floor)->toBe(3)
        ->and($apt->area)->toBe('120.50')
        ->and($apt->building_id)->toBe($this->building->id);

    $this->get(route('admin.buildings.show', $this->building))
        ->assertSee('3B')->assertSee('Rami Haddad')->assertSeeInOrder(['Total area', '120.5', 'm²']);
});

test('admin creates an apartment with an existing owner, who then sees both under one login', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->owner()->create();
    Apartment::create(['building_id' => $this->building->id, 'number' => '1A', 'area' => 80, 'owner_id' => $owner->id]);

    Livewire::test('pages::admin.apartment-form', ['building' => $this->building])
        ->set('number', '2A')
        ->set('area', '95')
        ->set('ownerMode', 'existing')
        ->set('owner_id', (string) $owner->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($owner->apartments()->pluck('number')->sort()->values()->all())->toBe(['1A', '2A'])
        ->and(User::count())->toBe(2);
});

test('apartment validation: area must be > 0, label unique per building, new owner phone unique', function () {
    $this->actingAs($this->admin);
    $taken = User::factory()->owner()->create(['phone' => '03123456']);
    Apartment::create(['building_id' => $this->building->id, 'number' => '1A', 'area' => 80, 'owner_id' => $taken->id]);

    Livewire::test('pages::admin.apartment-form', ['building' => $this->building])
        ->set('number', '1A')
        ->set('area', '0')
        ->set('ownerMode', 'new')
        ->set('owner_name', 'X')
        ->set('owner_phone', '03 123 456')
        ->set('owner_password', 'secret-pass')
        ->call('save')
        ->assertHasErrors(['number', 'area', 'owner_phone']);
});

test('deleting an apartment with payments is blocked with a message; without history it is deleted', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->owner()->create();
    $apt = Apartment::create(['building_id' => $this->building->id, 'number' => '1A', 'area' => 80, 'owner_id' => $owner->id]);
    Payment::create(['apartment_id' => $apt->id, 'amount_cents' => 1000, 'payment_date' => now(), 'method' => 'cash']);

    Livewire::test('pages::admin.apartment-form', ['apartment' => $apt])
        ->call('delete')
        ->assertSet('deleteBlocked', true)
        ->assertSee('This apartment cannot be deleted.');
    expect($apt->fresh())->not->toBeNull();

    $empty = Apartment::create(['building_id' => $this->building->id, 'number' => '2A', 'area' => 80, 'owner_id' => $owner->id]);
    Livewire::test('pages::admin.apartment-form', ['apartment' => $empty])
        ->call('delete')
        ->assertRedirect(route('admin.buildings.show', $this->building));
    expect($empty->fresh())->toBeNull();
});

test('owners page lists owners with their apartments', function () {
    $owner = User::factory()->owner()->create(['name' => 'Rami Haddad']);
    Apartment::create(['building_id' => $this->building->id, 'number' => '7C', 'area' => 80, 'owner_id' => $owner->id]);

    $this->actingAs($this->admin)->get(route('admin.owners.index'))
        ->assertOk()->assertSee('Rami Haddad')->assertSee('7C');
});

test('admin edits an owner; an empty username is generated from the phone', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->owner()->create();

    Livewire::test('pages::admin.owner-form', ['owner' => $owner])
        ->set('name', 'New Name')
        ->set('phone', '71 222 333')
        ->set('username', '')
        ->call('save')
        ->assertHasNoErrors();

    $owner->refresh();
    expect($owner->name)->toBe('New Name')
        ->and($owner->phone)->toBe('71222333')
        ->and($owner->username)->toBe('owner71222333');

    Livewire::test('pages::admin.owner-form', ['owner' => $owner])
        ->set('username', '12345')
        ->call('save')
        ->assertHasErrors(['username']);
});

test('admin resets an owner password and the owner can log in with it', function () {
    $owner = User::factory()->owner()->create(['phone' => '03123456']);

    $this->actingAs($this->admin);
    Livewire::test('pages::admin.owner-form', ['owner' => $owner])
        ->set('password', 'brand-new-pass')
        ->call('setPassword')
        ->assertHasNoErrors()
        ->assertSet('password', '');

    auth()->logout();

    $this->post(route('login.store'), ['login' => '03 123 456', 'password' => 'brand-new-pass'])
        ->assertRedirect('/my');
    $this->assertAuthenticatedAs($owner);
});

test('owners get 403 on apartment and owner admin pages', function () {
    $owner = User::factory()->owner()->create();
    $apt = Apartment::create(['building_id' => $this->building->id, 'number' => '1A', 'area' => 80, 'owner_id' => $owner->id]);

    $this->actingAs($owner);
    $this->get(route('admin.apartments.create', $this->building))->assertForbidden();
    $this->get(route('admin.apartments.edit', $apt))->assertForbidden();
    $this->get(route('admin.owners.index'))->assertForbidden();
    $this->get(route('admin.owners.edit', $owner))->assertForbidden();
});
