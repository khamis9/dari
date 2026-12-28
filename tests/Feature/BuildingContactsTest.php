<?php

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->other = Property::factory()->create(['name' => 'Marina Tower']);

    $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khoury', 'phone' => '03111222']);
    $this->karim = User::factory()->client()->create(['name' => 'Karim Fares', 'phone' => '70333444']);
    $this->nadineApt = Property::factory()->unitOf($this->building, $this->nadine)->create(['name' => '1B']);
    Property::factory()->unitOf($this->other, $this->karim)->create(['name' => '4B']);

    // Money the contacts must never see.
    $expense = Expense::create(['property_id' => $this->building->id, 'title' => 'Generator diesel', 'amount_cents' => 123456, 'expense_date' => '2026-12-01']);
    $expense->recalculateCharges();
    Payment::create(['property_id' => $this->nadineApt->id, 'amount_cents' => 77700, 'payment_date' => '2026-12-02', 'method' => 'cash']);

    $this->notice = Announcement::create(['property_id' => $this->building->id, 'title' => 'Water cut on Thursday', 'body' => 'From 9 to 1.', 'announcement_date' => '2026-12-05']);
    Announcement::create(['property_id' => $this->other->id, 'title' => 'Marina notice', 'body' => 'x', 'announcement_date' => '2026-12-05']);
    Announcement::create(['client_id' => $this->nadine->id, 'title' => 'Your balcony', 'body' => 'Fixed.', 'announcement_date' => '2026-12-06']);
});

function contacts(Property $building)
{
    return Livewire::actingAs(test()->admin)->test('building-contacts', ['building' => $building]);
}

test('a building can have no contacts: the section says so, and the building page works as before', function () {
    $this->actingAs($this->admin)->get(route('admin.buildings.show', $this->building))->assertOk()
        ->assertSee('Building contacts')
        ->assertSee('data-test="add-concierge"', false)
        ->assertSee('data-test="add-representative"', false)
        ->assertSee('data-test="add-union"', false)
        ->assertSee('Building responsible, appointed by the company')
        ->assertSee('Building responsible, owners\' union');
});

test('the admin adds a concierge by name and phone, with the same WhatsApp invite as clients', function () {
    $component = contacts($this->building)
        ->call('edit', 'concierge')
        ->set('conciergeName', 'Abu Ali')
        ->set('conciergePhone', '03 777 888')
        ->call('saveConcierge')
        ->assertHasNoErrors();

    $concierge = User::firstWhere('phone', '03777888');
    expect($concierge)->role->toBe(Role::Concierge)->username->toBe('keeper03777888')
        ->and($concierge->accountStatus())->toBe('invited')
        ->and($this->building->fresh()->concierge_id)->toBe($concierge->id)
        ->and($component->get('inviteUrl'))->toStartWith('https://wa.me/9613777888?text=');

    $component->assertSee('Abu Ali')->assertSee('data-test="send-invite"', false);
});

test('a client\'s phone is refused for the keeper: a client can be one of the two responsibles instead', function () {
    contacts($this->building)
        ->set('conciergeName', 'Nadine')
        ->set('conciergePhone', '03 111 222')
        ->call('saveConcierge')
        ->assertHasErrors(['conciergePhone']);

    expect($this->building->fresh()->concierge_id)->toBeNull()
        ->and($this->nadine->fresh()->role)->toBe(Role::Client);
});

test('changing or removing the concierge ends the old access, unless they still look after another building', function () {
    $abu = User::factory()->concierge()->create(['phone' => '03777888']);
    $this->building->forceFill(['concierge_id' => $abu->id])->save();
    $this->other->forceFill(['concierge_id' => $abu->id])->save();

    // Removed here, still concierge of Marina Tower: keeps access.
    contacts($this->building)->call('removeConcierge');
    expect($this->building->fresh()->concierge_id)->toBeNull()
        ->and($abu->fresh()->isDeactivated())->toBeFalse();

    // Replaced at Marina Tower too: no building left, no access.
    contacts($this->other)
        ->set('conciergeName', 'Hassan Mrad')
        ->set('conciergePhone', '71 222 333')
        ->call('saveConcierge')
        ->assertHasNoErrors();
    expect($abu->fresh()->isDeactivated())->toBeTrue()
        ->and($this->other->fresh()->concierge->name)->toBe('Hassan Mrad');

    // Added again later by the same phone: the same account, reactivated with a new setup link.
    $component = contacts($this->building)
        ->set('conciergeName', 'Abu Ali')
        ->set('conciergePhone', '03 777 888')
        ->call('saveConcierge')
        ->assertHasNoErrors();
    expect($this->building->fresh()->concierge_id)->toBe($abu->id)
        ->and($abu->fresh()->isDeactivated())->toBeFalse()
        ->and($component->get('inviteUrl'))->not->toBeNull()
        ->and(User::where('role', Role::Concierge)->count())->toBe(2);
});

test('the responsible appointed by the company is one of the building\'s clients and keeps their client access', function () {
    contacts($this->building)
        ->call('edit', 'representative')
        ->set('representativeId', (string) $this->karim->id)
        ->call('saveRepresentative')
        ->assertHasErrors(['representativeId']);

    contacts($this->building)
        ->set('representativeId', (string) $this->nadine->id)
        ->call('saveRepresentative')
        ->assertHasNoErrors();

    expect($this->building->fresh()->representative_id)->toBe($this->nadine->id);

    $this->actingAs($this->nadine)->get(route('client.home'))->assertOk()
        ->assertSee('data-test="representative-card"', false)->assertSee('Sahat Residence');
    $this->get(route('client.properties.show', $this->nadineApt))->assertOk();
    $this->get(route('contact.buildings.show', $this->building))->assertOk()->assertSee('Water cut on Thursday');

    contacts($this->building)->call('removeRepresentative');
    expect($this->building->fresh()->representative_id)->toBeNull();
    $this->actingAs($this->nadine)->get(route('contact.buildings.show', $this->building))->assertNotFound();
});

test('the responsible appointed by the company is cleared once they no longer own a unit in the building', function () {
    $this->building->forceFill(['representative_id' => $this->nadine->id])->save();

    $this->nadineApt->update(['owner_id' => $this->karim->id]);

    expect($this->building->fresh()->representative_id)->toBeNull();
});

test('a concierge logs in to their building\'s announcements, and sees nothing else', function () {
    $abu = User::factory()->concierge()->create(['name' => 'Abu Ali']);
    $this->building->forceFill(['concierge_id' => $abu->id])->save();
    $this->actingAs($abu);

    $this->get('/dashboard')->assertRedirect('/building');
    $html = $this->get(route('contact.home'))->assertOk()->assertSee('Sahat Residence')->assertDontSee('Marina Tower')->getContent();
    $page = $this->get(route('contact.buildings.show', $this->building))->assertOk()
        ->assertSee('Water cut on Thursday')->assertSee('data-test="contact-role"', false)
        ->assertDontSee('Marina notice')->assertDontSee('Your balcony')->getContent();
    $this->get(route('contact.announcements.show', [$this->building, $this->notice]))->assertOk()->assertSee('From 9 to 1.');

    // No amount, unit or client anywhere.
    foreach ([$html, $page] as $content) {
        expect($content)->not->toMatch('/\$\s?\d/')->not->toContain('1,234.56')->not->toContain('Nadine Khoury')->not->toContain('Generator diesel');
    }

    // Another building, and every money or admin route: refused.
    $this->get(route('contact.buildings.show', $this->other))->assertNotFound();
    $this->get(route('client.home'))->assertForbidden();
    $this->get(route('client.properties.show', $this->nadineApt))->assertForbidden();
    $this->get(route('admin.home'))->assertForbidden();
    $this->get(route('admin.buildings.show', $this->building))->assertForbidden();
    $this->get(route('admin.properties.show', $this->nadineApt))->assertForbidden();
    $this->get(route('admin.clients.index'))->assertForbidden();
});

test('a building contact opens the photos of their building\'s announcements only', function () {
    Storage::fake('local');
    $abu = User::factory()->concierge()->create();
    $this->building->forceFill(['concierge_id' => $abu->id])->save();

    $mine = $this->notice->photos()->create(['kind' => 'gallery', 'path' => UploadedFile::fake()->image('a.jpg')->store('announcements', 'local'), 'position' => 0]);
    $personal = Announcement::where('title', 'Your balcony')->sole()->photos()->create(['kind' => 'gallery', 'path' => UploadedFile::fake()->image('b.jpg')->store('announcements', 'local'), 'position' => 0]);

    $this->actingAs($abu);
    $this->get(route('announcement-photos.show', $mine))->assertOk();
    $this->get(route('announcement-photos.show', $personal))->assertNotFound();
});

test('a client who is no building\'s contact has an empty contact home and no building page', function () {
    $this->actingAs($this->karim)->get(route('contact.home'))->assertOk()->assertSee('You are not a contact of any building at the moment.');
    $this->get(route('contact.buildings.show', $this->other))->assertNotFound();
});

test('only the admin manages contacts', function () {
    Livewire::actingAs($this->nadine)->test('building-contacts', ['building' => $this->building])->assertForbidden();
});
