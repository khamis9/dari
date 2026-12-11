<?php

use App\Enums\Role;
use App\Models\Property;
use App\Models\Payment;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create();
});

test('admin creates an apartment with a new owner', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.property-form', ['building' => $this->building])
        ->set('name', '3B')
        ->set('floor', '٣')
        ->set('area', '120,5')
        ->set('clientMode', 'new')
        ->set('client_name', 'Rami Haddad')
        ->set('client_phone', '+961 3 123 456')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.clients.show', User::firstWhere('phone', '03123456')));

    // No password asked: the owner is invited and gets a setup link on their page.
    $owner = User::firstWhere('phone', '03123456');
    expect($owner->role)->toBe(Role::Client)
        ->and($owner->username)->toBe('client03123456')
        ->and($owner->accountStatus())->toBe('invited')
        ->and($owner->setup_token)->not->toBeNull()
        ->and(session('setup_link.'.$owner->id))->toContain('/setup-password/'.$owner->id);

    $apt = $owner->properties()->sole();
    expect($apt->name)->toBe('3B')
        ->and($apt->floor)->toBe(3)
        ->and($apt->area)->toBe('120.50')
        ->and($apt->building_id)->toBe($this->building->id);

    $this->get(route('admin.buildings.show', $this->building))
        ->assertSee('3B')->assertSee('Rami Haddad')->assertSeeInOrder(['Total area', '120.5', 'm²']);
});

test('admin creates an apartment with an existing owner, who then sees both under one login', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->client()->create();
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '1A', 'area' => 80, 'owner_id' => $owner->id]);

    Livewire::test('pages::admin.property-form', ['building' => $this->building])
        ->set('name', '2A')
        ->set('area', '95')
        ->set('clientMode', 'existing')
        ->set('client_id', (string) $owner->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($owner->properties()->pluck('name')->sort()->values()->all())->toBe(['1A', '2A'])
        ->and(User::count())->toBe(2);
});

test('apartment validation: area must be > 0, label unique per building, new owner phone unique', function () {
    $this->actingAs($this->admin);
    $taken = User::factory()->client()->create(['phone' => '03123456']);
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '1A', 'area' => 80, 'owner_id' => $taken->id]);

    Livewire::test('pages::admin.property-form', ['building' => $this->building])
        ->set('name', '1A')
        ->set('area', '0')
        ->set('clientMode', 'new')
        ->set('client_name', 'X')
        ->set('client_phone', '03 123 456')
        ->call('save')
        ->assertHasErrors(['name', 'area', 'client_phone']);
});

test('deleting an apartment with payments is blocked with a message; without history it is deleted', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->client()->create();
    $apt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '1A', 'area' => 80, 'owner_id' => $owner->id]);
    Payment::create(['property_id' => $apt->id, 'amount_cents' => 1000, 'payment_date' => now(), 'method' => 'cash']);

    Livewire::test('pages::admin.property-form', ['property' => $apt])
        ->call('delete')
        ->assertSet('deleteBlocked', true)
        ->assertSee('This property cannot be deleted.');
    expect($apt->fresh())->not->toBeNull();

    $empty = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '2A', 'area' => 80, 'owner_id' => $owner->id]);
    Livewire::test('pages::admin.property-form', ['property' => $empty])
        ->call('delete')
        ->assertRedirect(route('admin.buildings.show', $this->building));
    expect($empty->fresh())->toBeNull();
});

test('owners page lists owners with their apartments', function () {
    $owner = User::factory()->client()->create(['name' => 'Rami Haddad']);
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '7C', 'area' => 80, 'owner_id' => $owner->id]);

    $this->actingAs($this->admin)->get(route('admin.clients.index'))
        ->assertOk()->assertSee('Rami Haddad')->assertSee('7C');
});

test('admin edits an owner; an empty username is generated from the phone', function () {
    $this->actingAs($this->admin);
    $owner = User::factory()->client()->create();

    Livewire::test('pages::admin.client-form', ['client' => $owner])
        ->set('name', 'New Name')
        ->set('phone', '71 222 333')
        ->set('username', '')
        ->call('save')
        ->assertHasNoErrors();

    $owner->refresh();
    expect($owner->name)->toBe('New Name')
        ->and($owner->phone)->toBe('71222333')
        ->and($owner->username)->toBe('client71222333');

    Livewire::test('pages::admin.client-form', ['client' => $owner])
        ->set('username', '12345')
        ->call('save')
        ->assertHasErrors(['username']);
});

test('owners get 403 on apartment and owner admin pages', function () {
    $owner = User::factory()->client()->create();
    $apt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '1A', 'area' => 80, 'owner_id' => $owner->id]);

    $this->actingAs($owner);
    $this->get(route('admin.units.create', $this->building))->assertForbidden();
    $this->get(route('admin.properties.edit', $apt))->assertForbidden();
    $this->get(route('admin.clients.index'))->assertForbidden();
    $this->get(route('admin.clients.edit', $owner))->assertForbidden();
});
