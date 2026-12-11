<?php

use App\Models\Announcement;
use App\Models\Property;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->building = Property::factory()->create();
    $this->actingAs(User::factory()->admin()->create());
});

test('building page lists announcements newest first with an add button', function () {
    Announcement::create(['property_id' => $this->building->id, 'title' => 'Water cut', 'body' => 'x', 'announcement_date' => '2026-11-01']);
    Announcement::create(['property_id' => $this->building->id, 'title' => 'Elevator repair', 'body' => 'x', 'announcement_date' => '2026-12-05']);
    Announcement::create(['property_id' => Property::factory()->create()->id, 'title' => 'Other building', 'body' => 'x', 'announcement_date' => '2026-12-06']);

    $this->get(route('admin.buildings.show', $this->building))
        ->assertOk()
        ->assertSee('Add announcement')
        ->assertSee(route('admin.announcements.create', $this->building))
        ->assertSeeInOrder(['Elevator repair', 'Water cut'])
        ->assertDontSee('Other building');
});

test('admin adds an announcement; date defaults to today in Beirut', function () {
    Livewire::test('pages::admin.announcement-form', ['building' => $this->building])
        ->assertSet('announcement_date', now('Asia/Beirut')->toDateString())
        ->set('title', '  Water cut ')
        ->set('body', "No water on Monday.\nSorry.")
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements']));

    $a = Announcement::sole();
    expect($a->property_id)->toBe($this->building->id)
        ->and($a->title)->toBe('Water cut')
        ->and($a->body)->toBe("No water on Monday.\nSorry.")
        ->and($a->announcement_date->toDateString())->toBe(now('Asia/Beirut')->toDateString());
});

test('title, body and date are required', function () {
    Livewire::test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('announcement_date', '')
        ->call('save')
        ->assertHasErrors(['title', 'body', 'announcement_date']);

    expect(Announcement::count())->toBe(0);
});

test('admin edits and deletes an announcement', function () {
    $a = Announcement::create(['property_id' => $this->building->id, 'title' => 'Old', 'body' => 'Old body', 'announcement_date' => '2026-11-01']);

    $this->get(route('admin.announcements.edit', $a))->assertOk()->assertSee('Old body');

    Livewire::test('pages::admin.announcement-form', ['announcement' => $a])
        ->assertSet('title', 'Old')
        ->assertSet('announcement_date', '2026-11-01')
        ->set('title', 'New')
        ->set('body', 'New body')
        ->set('announcement_date', '2026-12-01')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements']));

    expect($a->fresh())->title->toBe('New')->body->toBe('New body')
        ->and($a->fresh()->announcement_date->toDateString())->toBe('2026-12-01');

    Livewire::test('pages::admin.announcement-form', ['announcement' => $a])
        ->call('delete')
        ->assertRedirect(route('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements']));

    expect(Announcement::count())->toBe(0);
});

test('owners cannot manage announcements', function () {
    $a = Announcement::create(['property_id' => $this->building->id, 'title' => 'T', 'body' => 'B', 'announcement_date' => '2026-11-01']);
    $this->actingAs(User::factory()->client()->create());

    $this->get(route('admin.announcements.create', $this->building))->assertForbidden();
    $this->get(route('admin.announcements.edit', $a))->assertForbidden();
});

test('admin list shows the "New" chip on announcements from the last 7 days only', function () {
    Announcement::create(['property_id' => $this->building->id, 'title' => 'Fresh one', 'body' => 'x', 'announcement_date' => now('Asia/Beirut')->toDateString()]);
    Announcement::create(['property_id' => $this->building->id, 'title' => 'Stale one', 'body' => 'x', 'announcement_date' => now('Asia/Beirut')->subDays(8)->toDateString()]);

    $html = $this->get(route('admin.buildings.show', $this->building))->assertOk()->getContent();

    // Once in the phone list and once in the desktop table, for the fresh one only.
    expect(substr_count($html, '>New</span>'))->toBe(2);
});
