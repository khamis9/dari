<?php

use App\Models\Announcement;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| A personal announcement is for one owner: nobody else sees it, even a neighbour in the same
| building who guesses its id, and only that owner is notified.
*/

beforeEach(function () {
    Storage::fake('local');

    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create();
    $this->alice = User::factory()->client()->create(['name' => 'Alice', 'locale' => 'en']);
    $this->neighbour = User::factory()->client()->create(['locale' => 'en']);
    $this->stranger = User::factory()->client()->create(['locale' => 'en']);

    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $this->alice->id, 'name' => '1', 'area' => 100]);
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $this->neighbour->id, 'name' => '2', 'area' => 100]);
    Property::create(['type' => 'apartment', 'building_id' => Property::factory()->create()->id, 'owner_id' => $this->stranger->id, 'name' => '3', 'area' => 100]);

    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['client' => $this->alice])
        ->set('title', 'Your balcony')->set('body', 'Private words.')
        ->set('picked.gallery', [UploadedFile::fake()->image('balcony.jpg')])
        ->call('save')
        ->assertHasNoErrors();

    $this->announcement = Announcement::sole();
    $this->photo = $this->announcement->photos()->sole();
});

test('the addressed owner sees it, marked as for them', function () {
    $this->actingAs($this->alice);

    $this->get(route('client.home'))->assertSee(['Your balcony', 'Just for you']);
    $this->get(route('client.announcements.show', $this->announcement))->assertOk()->assertSee(['Private words.', 'Just for you']);
    $this->get($this->photo->url())->assertOk();
});

test('only the addressed owner is notified', function () {
    expect($this->alice->notifications()->sole()->type)->toBe(NewAnnouncement::class)
        ->and($this->neighbour->notifications()->count())->toBe(0)
        ->and($this->stranger->notifications()->count())->toBe(0)
        ->and($this->admin->notifications()->count())->toBe(0);
});

test('nobody else can see it, not even by its id', function (string $who) {
    $notification = $this->alice->notifications()->sole();
    $this->actingAs($this->{$who});

    $this->get(route('client.home'))->assertOk()->assertDontSee('Your balcony')->assertDontSee('Private words.');
    $this->get(route('client.notifications.index'))->assertOk()->assertDontSee('Your balcony');
    $this->get(route('client.announcements.show', $this->announcement->id))->assertNotFound();
    $this->get(route('announcement-photos.show', $this->photo->id))->assertNotFound();
    $this->get(route('client.notifications.open', $notification->id))->assertNotFound();
    $this->get(route('admin.announcements.edit', $this->announcement->id))->assertForbidden();

    expect($notification->fresh()->read_at)->toBeNull();
})->with(['a neighbour in the same building' => 'neighbour', 'an owner elsewhere' => 'stranger']);

test('a visitor who is not logged in is sent to the login page', function () {
    auth()->logout();

    $this->get(route('client.announcements.show', $this->announcement))->assertRedirect(route('login'));
    $this->get($this->photo->url())->assertRedirect(route('login'));
});

test('it is not listed among the building\'s announcements', function () {
    $this->actingAs($this->admin)->get(route('admin.buildings.show', $this->building))
        ->assertOk()->assertDontSee('Your balcony');
});
