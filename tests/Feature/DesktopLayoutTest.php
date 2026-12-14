<?php

use App\Models\Announcement;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Notifications\BalanceReminder;
use App\Support\History;
use App\Support\MainNav;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

/*
| Desktop and tablet layout (lg, 1024px and up): a sidebar with the main sections, breadcrumbs, tables
| with search and sorting. Phones keep their own layout; both are in the page, CSS shows one.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Georges']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
});

test('admin pages have the sidebar with Properties, Clients, Rentals, Maintenance, Services, Dashboard and Settings, the current one marked', function () {
    $this->actingAs($this->admin);

    $html = $this->get(route('admin.clients.index'))->assertOk()->getContent();

    expect($html)->toContain('data-test="sidebar"')
        ->toContain('data-test="sidebar-toggle"')
        ->toContain('data-test="sidebar-user-button"');

    $items = MainNav::items($this->admin);
    expect(array_column($items, 'label'))->toBe(['Properties', 'Clients', 'Rentals', 'Maintenance', 'Services', 'Dashboard', 'Settings'])
        // Seven do not fit in the phone tab bar: the Dashboard and Settings are in the avatar menu there.
        ->and(array_column(MainNav::tabs($this->admin), 'label'))->toBe(['Properties', 'Clients', 'Rentals', 'Maintenance', 'Services']);

    // On the clients page only "Clients" is current: in the sidebar and in the phone tab bar.
    $this->get(route('admin.clients.index'));
    expect(collect(MainNav::items($this->admin))->firstWhere('active', true)['label'])->toBe('Clients');
    expect(substr_count($html, 'aria-current="page"'))->toBe(2);

    // A building's pages belong to Properties.
    $this->get(route('admin.buildings.show', $this->building))->assertOk();
    expect(collect(MainNav::items($this->admin))->firstWhere('active', true)['label'])->toBe('Properties');
});

test('owners get Home, Maintenance, Notifications (with the unread count) and Settings in the sidebar', function () {
    $owner = User::factory()->client()->create();
    $apartment = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $owner->id, 'name' => '3', 'area' => 100]);
    $owner->notify(new BalanceReminder([['id' => $apartment->id, 'name' => '3', 'cents' => 1000]]));

    $this->actingAs($owner);
    $html = $this->get(route('client.home'))->assertOk()->getContent();

    $items = MainNav::items($owner);
    expect(array_column($items, 'label'))->toBe(['Home', 'Maintenance', 'Notifications', 'Settings'])
        ->and($items[2]['badge'])->toBe(1);

    // The badge in the sidebar and in the phone tab bar.
    expect($html)->toContain('data-test="sidebar"')
        ->and(substr_count($html, 'data-test="unread-count"'))->toBe(2);
});

test('detail pages show breadcrumbs back to their section', function () {
    $owner = User::factory()->client()->create(['name' => 'Nadine Khoury']);
    $apartment = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $owner->id, 'name' => '2A', 'area' => 140]);

    $this->actingAs($this->admin)->get(route('admin.properties.show', $apartment))->assertOk()
        ->assertSee('aria-label="Breadcrumb"', false)
        ->assertSeeInOrder(['Properties', 'Sahat Residence', 'Apartment 2A']);

    $this->get(route('admin.payments.create', $apartment))->assertOk()
        ->assertSeeInOrder(['aria-label="Breadcrumb"', 'Sahat Residence', 'Apartment 2A', 'Record payment'], false);
});

test('the building page lists apartments in a sortable, searchable desktop table as well as phone cards', function () {
    $owner = User::factory()->client()->create(['name' => 'Karim Fares', 'phone' => '03123456']);
    $apartment = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $owner->id, 'name' => '3A', 'floor' => 3, 'area' => 150]);
    Payment::create(['property_id' => $apartment->id, 'amount_cents' => 2500, 'payment_date' => '2026-12-01', 'method' => 'cash']);

    $html = $this->actingAs($this->admin)->get(route('admin.buildings.show', $this->building))->assertOk()->getContent();

    expect($html)->toContain('x-data="dataTable(')
        ->toContain('data-href="'.route('admin.properties.show', $apartment).'"')
        ->toContain('x-bind:aria-sort="ariaSort(\'balance\')"')
        // Search finds the owner by name and by phone as written or as shown.
        ->toContain('data-search="3A Apartment Karim Fares 03123456 03 123 456"');
});

test('the apartment history shows the balance after each charge and payment', function () {
    $rows = collect([
        ['key' => 'p', 'cents' => -15000],
        ['key' => 'c2', 'cents' => 8640],
        ['key' => 'c1', 'cents' => 12000],
    ]);

    expect(History::withBalanceAfter($rows)->pluck('after', 'key')->all())
        ->toBe(['p' => 5640, 'c2' => 20640, 'c1' => 12000]);
});

describe('owners search', function () {
    beforeEach(function () {
        $other = Property::factory()->create(['name' => 'Marina Tower']);

        $this->georges = User::factory()->client()->create(['name' => 'Georges Khalil', 'phone' => '03123456', 'username' => 'gkhalil']);
        $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khawaja', 'phone' => '+965 5123 4567']);
        $this->rami = User::factory()->client()->create(['name' => 'Rami Haddad', 'phone' => '70987654']);

        Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $this->georges->id, 'name' => '2A', 'area' => 100]);
        Property::create(['type' => 'apartment', 'building_id' => $other->id, 'owner_id' => $this->georges->id, 'name' => '4B', 'area' => 100]);
        Property::create(['type' => 'apartment', 'building_id' => $other->id, 'owner_id' => $this->nadine->id, 'name' => '1A', 'area' => 100]);
        Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $this->rami->id, 'name' => '7C', 'area' => 100]);

        $this->actingAs($this->admin);
    });

    $names = fn ($component) => $component->instance()->owners->pluck('name')->all();

    test('finds owners by name, username, phone, apartment or building as you type', function (string $search, array $expected) use ($names) {
        $component = Livewire::test('pages::admin.clients')->set('search', $search)->assertOk();

        expect($names($component))->toBe($expected);
    })->with([
        'part of a name' => ['kha', ['Georges Khalil', 'Nadine Khawaja']],
        'any case' => ['RAMI', ['Rami Haddad']],
        'username' => ['gkhal', ['Georges Khalil']],
        'phone with spaces' => ['03 123', ['Georges Khalil']],
        'Lebanese number in international format' => ['+961 3 123 456', ['Georges Khalil']],
        'foreign number' => ['+965 5123', ['Nadine Khawaja']],
        'Arabic digits' => ['٧٠ ٩٨٧', ['Rami Haddad']],
        'apartment number' => ['7c', ['Rami Haddad']],
        'building and apartment' => ['marina 1a', ['Nadine Khawaja']],
        'building' => ['sahat', ['Georges Khalil', 'Rami Haddad']],
    ]);

    test('the search is in the address and shows a count, or a message when nothing matches', function () {
        $this->get(route('admin.clients.index', ['q' => 'haddad']))->assertOk()
            ->assertSee('Rami Haddad')->assertDontSee('Nadine Khawaja')
            ->assertSee('1 result for “haddad”');

        $this->get(route('admin.clients.index', ['q' => 'zzz']))->assertOk()
            ->assertSee('data-test="no-results"', false)
            ->assertSee('No clients match “zzz”.');
    });

    test('the desktop table sorts by balance; each owner\'s balance is the sum of their apartments', function () use ($names) {
        $expense = Expense::create(['property_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 10000, 'expense_date' => '2026-12-01']);
        $expense->recalculateCharges();

        $component = Livewire::test('pages::admin.clients')->call('sortBy', 'balance');
        expect($names($component))->toBe(['Nadine Khawaja', 'Georges Khalil', 'Rami Haddad'])
            ->and($component->instance()->owners->firstWhere('name', 'Georges Khalil')->balance_cents)->toBe(5000)
            ->and($component->instance()->totals)->toBe(['owners' => 3, 'owing' => 2]);

        $component->call('sortBy', 'balance');
        expect($names($component)[2])->toBe('Nadine Khawaja');

        // Anything else is ignored.
        $component->call('sortBy', 'password')->assertSet('sort', 'balance');
    });
});

describe('photo upload errors', function () {
    beforeEach(fn () => Storage::fake('local'));

    // What Livewire's upload endpoint says about a file PHP rejected (bigger than upload_max_filesize).
    $uploadError = function (): string {
        $tooBig = new UploadedFile(__FILE__, 'big.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

        return Validator::make(['files' => [$tooBig]], ['files.*' => FileUploadConfiguration::rules()])->errors()->first('files.0');
    };

    test('a failed upload gets a readable message, not a field name', function (string $locale, string $expected) use ($uploadError) {
        app()->setLocale($locale);

        expect($uploadError())->toBe($expected);
    })->with([
        'English' => ['en', 'This photo could not be uploaded. Try again, or choose a smaller photo.'],
        'Arabic' => ['ar', 'تعذّر رفع هذه الصورة. حاول مرة أخرى أو اختر صورة أصغر.'],
    ]);

    test('the announcement form shows it under its photos, without "picked.gallery" or "files.0"', function () use ($uploadError) {
        $this->actingAs($this->admin);
        $json = json_encode(['errors' => ['files.0' => [$uploadError()]]]);

        // Livewire reports a rejected upload by calling _uploadErrored with the endpoint's answer...
        $component = Livewire::test('pages::admin.announcement-form', ['building' => $this->building])
            ->call('_uploadErrored', 'picked.gallery', $json, true)
            ->assertHasErrors('picked.gallery.0');

        expect($component->errors()->first('picked.gallery.0'))->toBe('This photo could not be uploaded. Try again, or choose a smaller photo.');

        // ...or without one, when the server failed (e.g. its upload folder is not writable).
        $component = Livewire::test('pages::admin.announcement-form', ['building' => $this->building])
            ->call('_uploadErrored', 'picked.gallery', null, true);
        expect($component->errors()->first('picked.gallery'))->toBe('The photos could not be uploaded. Try again, or choose a smaller photo.');

        app()->setLocale('ar');
        $component = Livewire::test('pages::admin.property-form')->call('_uploadErrored', 'photo', null, false);
        expect($component->errors()->first('photo'))->toBe('تعذّر رفع الصورة. حاول مرة أخرى أو اختر صورة أصغر.');
    });

    test('a photo that is too large or not an image says so plainly', function () {
        $this->actingAs($this->admin);

        $component = Livewire::test('pages::admin.announcement-form', ['building' => $this->building])
            ->set('picked.gallery', [UploadedFile::fake()->image('big.jpg')->size(Property::PHOTO_MAX_KB + 100)]);
        expect($component->errors()->first('picked.gallery'))->toBe('This photo is too large: 5 MB at most.');

        Livewire::test('pages::admin.property-form')
            ->set('name', 'X')
            ->set('photo', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
            ->call('save')
            ->assertHasErrors(['photo' => 'mimes']);
    });
});

test('owner home and notifications show their lists as desktop tables', function () {
    $owner = User::factory()->client()->create();
    $apartment = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'owner_id' => $owner->id, 'name' => '3', 'area' => 100]);
    Announcement::create(['property_id' => $this->building->id, 'title' => 'Water tank cleaning', 'body' => 'Saturday', 'announcement_date' => now('Asia/Beirut')->toDateString()]);
    $owner->notify(new BalanceReminder([['id' => $apartment->id, 'name' => '3', 'cents' => 1000]]));

    $this->actingAs($owner);

    $this->get(route('client.home'))->assertOk()
        ->assertSee('Search announcements')
        ->assertSee('data-href="'.route('client.announcements.show', Announcement::first()).'"', false);

    $this->get(route('client.notifications.index'))->assertOk()
        ->assertSee('Search notifications')
        ->assertSee('data-test="mark-all-read-desktop"', false)
        ->assertDontSee('data-reload', false);
});
