<?php

use App\Models\Announcement;
use App\Models\AnnouncementPhoto;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create();
    $this->alice = User::factory()->client()->create(['name' => 'Alice']);
    $this->bob = User::factory()->client()->create(['name' => 'Bob']);
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $this->alice->id, 'name' => '1', 'area' => 100]);
    Property::create(['type' => 'apartment', 'building_id' => Property::factory()->create()->id, 'owner_id' => $this->bob->id, 'name' => '2', 'area' => 100]);
});

function notice(array $target, array $kinds = []): Announcement
{
    $announcement = Announcement::create([...$target, 'title' => 'Lift fixed', 'body' => 'Done', 'announcement_date' => '2026-12-09']);

    foreach ($kinds as $position => $kind) {
        $path = UploadedFile::fake()->image('p.jpg')->store('announcements', 'local');
        $announcement->photos()->create(['kind' => $kind, 'path' => $path, 'position' => $position]);
    }

    return $announcement;
}

function images(int $count): array
{
    return array_map(fn (int $i) => UploadedFile::fake()->image("photo{$i}.jpg", 40, 30), range(1, $count));
}

/** The phone notification as the owner's device receives it. */
function push(Announcement $announcement, User $owner): array
{
    $notification = new NewAnnouncement($announcement);
    $notification->id = (string) Str::uuid();

    return $notification->toWebPush($owner)->toArray();
}

test('admin adds gallery, before and after photos, stored privately under random names', function () {
    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('title', 'Lift fixed')->set('body', 'Done')
        ->set('picked.gallery', images(2))
        ->set('picked.before', [UploadedFile::fake()->image('before.png')])
        ->set('picked.after', [UploadedFile::fake()->image('after.webp')])
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements']));

    $photos = Announcement::sole()->photos;

    expect($photos->pluck('kind')->all())->toBe(['gallery', 'gallery', 'before', 'after']);

    foreach ($photos as $photo) {
        Storage::disk('local')->assertExists($photo->path);
        expect($photo->path)->toMatch('#^announcements/[A-Za-z0-9]{40}\.(jpg|png|webp)$#');
    }

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('no more than 6 photos, counting all three sets', function () {
    $form = Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('title', 'T')->set('body', 'B')
        ->set('picked.gallery', images(5))
        ->set('picked.before', images(2))
        ->assertHasErrors('picked.before');

    expect($form->instance()->photoCount())->toBe(6);

    $form->call('save')->assertHasNoErrors();

    expect(AnnouncementPhoto::count())->toBe(6);
});

test('the limit also holds when the browser fills the upload list itself', function () {
    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('title', 'T')->set('body', 'B')
        ->set('uploads.gallery', images(7))
        ->call('save')
        ->assertHasErrors('picked.gallery');

    expect(Announcement::count())->toBe(0);
});

test('a picked photo can be taken out again before saving', function () {
    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('title', 'T')->set('body', 'B')
        ->set('picked.gallery', images(3))
        ->assertSeeHtml("discardUpload('gallery', 2)")
        ->call('discardUpload', 'gallery', 1)
        ->call('save')
        ->assertHasNoErrors();

    expect(AnnouncementPhoto::count())->toBe(2);
});

test('only real JPEG, PNG or WebP images up to 5 MB are accepted', function (Closure $file) {
    $form = Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('picked.gallery', [$file()])
        ->assertHasErrors('picked.gallery');

    expect($form->instance()->photoCount())->toBe(0);
})->with([
    'a script renamed to .jpg' => [fn () => UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1;')],
    'an SVG' => [fn () => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')],
    'a GIF' => [fn () => UploadedFile::fake()->image('x.gif')],
    'over 5 MB' => [fn () => UploadedFile::fake()->image('big.jpg')->size(5121)],
]);

test('editing removes and adds photos, and the removed file is deleted', function () {
    $announcement = notice(['property_id' => $this->building->id], ['gallery', 'gallery']);
    [$first, $second] = $announcement->photos;

    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['announcement' => $announcement])
        ->call('removePhoto', $first->id)
        ->set('picked.after', images(1))
        ->call('save')
        ->assertHasNoErrors();

    expect($announcement->photos()->pluck('kind')->all())->toBe(['gallery', 'after']);
    Storage::disk('local')->assertMissing($first->path);
    Storage::disk('local')->assertExists($second->path);
});

test('the form cannot remove another announcement\'s photo', function () {
    $mine = notice(['property_id' => $this->building->id]);
    $other = notice(['property_id' => $this->building->id], ['gallery']);

    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['announcement' => $mine])
        ->call('removePhoto', $other->photos->first()->id)
        ->call('save');

    expect($other->photos()->count())->toBe(1);
});

test('deleting an announcement deletes its photos and files', function () {
    $announcement = notice(['property_id' => $this->building->id], ['gallery', 'before', 'after']);
    $paths = $announcement->photos->pluck('path');

    Livewire::actingAs($this->admin)->test('pages::admin.announcement-form', ['announcement' => $announcement])->call('delete');

    expect(AnnouncementPhoto::count())->toBe(0);
    $paths->each(fn ($path) => Storage::disk('local')->assertMissing($path));
});

test('deleting an owner deletes their personal announcements\' files', function () {
    $path = notice(['client_id' => $this->alice->id], ['gallery'])->photos->first()->path;
    $this->alice->properties()->update(['owner_id' => null]);

    $this->alice->delete();

    expect(Announcement::count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});

test('admin writes a personal announcement from the owner page', function () {
    Notification::fake();

    $this->actingAs($this->admin)->get(route('admin.clients.show', $this->alice))
        ->assertOk()->assertSee('Personal announcements')->assertSee(route('admin.clients.announcements.create', $this->alice));

    $this->get(route('admin.clients.announcements.create', $this->alice))->assertOk()->assertSee('only Alice sees it');

    Livewire::test('pages::admin.announcement-form', ['client' => $this->alice])
        ->set('title', 'Your balcony')->set('body', 'Fixed.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.clients.show', $this->alice));

    expect(Announcement::sole())->client_id->toBe($this->alice->id)->property_id->toBeNull();

    Notification::assertSentTo($this->alice, NewAnnouncement::class);
    Notification::assertNotSentTo($this->bob, NewAnnouncement::class);

    $this->get(route('admin.announcements.edit', Announcement::sole()))->assertOk()->assertSee('Your balcony');
});

test('a personal announcement cannot be addressed to an admin account', function () {
    $this->actingAs($this->admin)->get(route('admin.clients.announcements.create', $this->admin))->assertNotFound();
});

test('only the addressed owner sees a personal announcement and its photos', function () {
    $announcement = notice(['client_id' => $this->alice->id], ['gallery']);
    $photo = $announcement->photos->first();

    $this->actingAs($this->alice);
    $this->get(route('client.home'))->assertSee('Lift fixed')->assertSee('Just for you');
    $this->get(route('client.announcements.show', $announcement))->assertOk()->assertSee($photo->url(), false);
    $this->get($photo->url())->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'max-age=86400, private');

    $this->actingAs($this->bob);
    $this->get(route('client.home'))->assertDontSee('Lift fixed');
    $this->get(route('client.announcements.show', $announcement))->assertNotFound();
    $this->get($photo->url())->assertNotFound();
});

test('building photos are for that building\'s owners and the admin only', function () {
    $photo = notice(['property_id' => $this->building->id], ['gallery'])->photos->first();

    $this->get($photo->url())->assertRedirect(route('login'));
    $this->actingAs($this->bob)->get($photo->url())->assertNotFound();
    $this->actingAs($this->alice)->get($photo->url())->assertOk();
    $this->actingAs($this->admin)->get($photo->url())->assertOk();
});

test('the owner page shows the gallery and the before/after comparison', function () {
    $announcement = notice(['property_id' => $this->building->id], ['gallery', 'gallery', 'before', 'after']);

    $this->actingAs($this->alice)->get(route('client.announcements.show', $announcement))
        ->assertOk()
        ->assertSee('data-test="gallery"', false)
        ->assertSee('data-test="viewer"', false)
        ->assertSee('data-test="compare"', false)
        ->assertSee('Before and after');
});

test('a lone "before" photo shows without a slider, and no photos shows neither', function () {
    $lone = notice(['property_id' => $this->building->id], ['before']);
    $none = notice(['property_id' => $this->building->id]);

    $this->actingAs($this->alice)->get(route('client.announcements.show', $lone))
        ->assertSee($lone->photos->first()->url(), false)
        ->assertDontSee('data-test="compare"', false)
        ->assertDontSee('data-test="gallery"', false);

    $this->get(route('client.announcements.show', $none))->assertDontSee('Before and after');
});

test('the phone notification shows the first photo through a signed link that works without a session', function () {
    $announcement = notice(['property_id' => $this->building->id], ['after', 'gallery']);

    $image = push($announcement, $this->alice)['image'];

    expect($image)->toStartWith('/push-photos/'.$announcement->photos->firstWhere('kind', 'gallery')->id.'/'.$this->alice->id);

    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

test('the signed link cannot be altered, reused by a stranger, or outlive access', function () {
    $announcement = notice(['property_id' => $this->building->id], ['gallery']);
    $image = push($announcement, $this->alice)['image'];

    // Another user id breaks the signature.
    $this->get(str_replace('/'.$this->alice->id.'?', '/'.$this->bob->id.'?', $image))->assertForbidden();
    $this->get(strtok($image, '?'))->assertForbidden();

    // Alice sold her apartment.
    $this->alice->properties()->update(['owner_id' => null]);
    $this->get($image)->assertNotFound();

    $this->travel(8)->days();
    $this->get($image)->assertForbidden();
});

test('an announcement without photos sends a notification without a picture', function () {
    $message = push(notice(['property_id' => $this->building->id]), $this->alice);

    expect($message)->not->toHaveKey('image');
});
