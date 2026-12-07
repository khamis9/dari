<?php

use App\Models\Building;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('public'));

test('admin sees buildings on the home grid', function () {
    Building::factory()->create(['name' => 'Cedar Tower']);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')->assertOk()->assertSee('Cedar Tower')->assertSee('Add building');
});

test('admin can create a building with a photo', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.building-form')
        ->set('name', 'Cedar Tower')
        ->set('address', 'Hamra, Beirut')
        ->set('notes', 'Generator on roof')
        ->set('photo', UploadedFile::fake()->image('b.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $b = Building::firstWhere('name', 'Cedar Tower');
    expect($b->address)->toBe('Hamra, Beirut');
    Storage::disk('public')->assertExists($b->photo_path);
});

test('admin can edit a building and replacing the photo deletes the old file', function () {
    $this->actingAs(User::factory()->admin()->create());
    $old = UploadedFile::fake()->image('old.jpg')->store('buildings', 'public');
    $b = Building::factory()->create(['photo_path' => $old]);

    Livewire::test('pages::admin.building-form', ['building' => $b])
        ->set('name', 'Renamed')
        ->set('photo', UploadedFile::fake()->image('new.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $b->refresh();
    expect($b->name)->toBe('Renamed');
    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($b->photo_path);
});

test('photo must be an image of at most 5MB', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.building-form')
        ->set('name', 'X')
        ->set('photo', UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'))
        ->call('save')
        ->assertHasErrors(['photo']);

    Livewire::test('pages::admin.building-form')
        ->set('name', 'X')
        ->set('photo', UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['photo']);
});

test('building page shows details and section headings', function () {
    $b = Building::factory()->create(['name' => 'Cedar Tower', 'address' => 'Hamra']);

    $this->actingAs(User::factory()->admin()->create())
        ->get("/admin/buildings/{$b->id}")
        ->assertOk()->assertSee('Cedar Tower')->assertSee('Hamra')
        ->assertSeeInOrder(['Apartments', 'Expenses', 'Payments', 'Announcements']);
});

test('owner gets 403 on all building routes', function () {
    $b = Building::factory()->create();
    $this->actingAs(User::factory()->owner()->create());

    $this->get('/admin')->assertForbidden();
    $this->get('/admin/buildings/create')->assertForbidden();
    $this->get("/admin/buildings/{$b->id}")->assertForbidden();
    $this->get("/admin/buildings/{$b->id}/edit")->assertForbidden();
});

test('photo urls are relative so they load from any host', function () {
    config(['app.url' => 'http://localhost:8000']);

    $b = Building::factory()->make(['photo_path' => 'buildings/a.jpg']);

    expect($b->photoUrl())->toBe('/storage/buildings/a.jpg');
});
