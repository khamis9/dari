<?php

use App\Enums\OptionList;
use App\Models\Option;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Support\Options;
use Livewire\Livewire;

/*
| "Add option" at the bottom of a form's pickers: the option is added to its list and chosen, and the rest of the
| form stays as typed. Admins only.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->client = User::factory()->client()->create();
    $this->building = Property::factory()->create();
    $this->actingAs($this->admin);
});

test('each list can be added to from the property form, and the new option is chosen and saved', function () {
    Livewire::test('pages::admin.property-form', ['forClient' => (string) $this->client->id])
        ->set('name', 'Faqra office')
        ->set('client_id', (string) $this->client->id)
        ->call('addOption', 'type', ['name_en' => 'Office', 'name_ar' => 'مكتب', 'use' => 'standalone'])
        ->call('addOption', 'region', ['name_en' => 'Dora', 'name_ar' => 'الدورة', 'group' => 'mount_lebanon'])
        ->call('addOption', 'neighborhood', ['name_en' => 'Badaro', 'name_ar' => 'بدارو'])
        ->call('addOption', 'cadastral_area', ['name_en' => 'Mazraa', 'name_ar' => 'المزرعة'])
        ->assertSet('name', 'Faqra office')
        ->call('save')
        ->assertHasNoErrors();

    $office = Property::firstWhere('name', 'Faqra office');
    expect($office->isStandalone())->toBeTrue()
        ->and($office->type->label())->toBe('Office')
        ->and($office->region->label('ar'))->toBe('الدورة')
        ->and($office->region->governorate()->value)->toBe('mount_lebanon')
        ->and($office->neighborhood->label())->toBe('Badaro')
        ->and($office->cadastral_area->label())->toBe('Mazraa');
});

test('adding returns the errors of its small form: both names, a governorate, a name in the list already', function () {
    $form = Livewire::test('pages::admin.property-form');
    $errors = fn (string $field, array $input) => array_keys($form->call('addOption', $field, $input)->effects['returns'][0]['errors'] ?? []);

    expect($errors('region', ['name_en' => 'Dora']))->toBe(['name_ar', 'group'])
        ->and($errors('region', ['name_en' => 'tyre', 'name_ar' => 'الدورة', 'group' => 'south']))->toBe(['name_en'])
        ->and($errors('type', ['name_en' => 'Building', 'name_ar' => 'مكتب', 'use' => 'standalone']))->toBe(['name_en'])
        ->and($errors('type', ['name_en' => 'Office', 'name_ar' => 'مكتب']))->toBe(['use'])
        // It must fit the form it is added from.
        ->and($errors('type', ['name_en' => 'Office', 'name_ar' => 'مكتب', 'use' => 'units']))->toBe(['use'])
        ->and($errors('neighborhood', ['name_en' => ['x'], 'name_ar' => str_repeat('ا', 81)]))->toBe(['name_en', 'name_ar']);

    $form->assertSet('region', '')->assertSet('type', 'building');
    expect(Options::all(OptionList::PropertyType))->toHaveCount(4)->and(Options::all(OptionList::Neighborhood))->toHaveCount(0);
});

test('the unit form adds types for units; a building\'s type is fixed', function () {
    $unit = Livewire::test('pages::admin.property-form', ['building' => $this->building])->assertSee('data-picker-add', false);
    expect($unit->call('addOption', 'type', ['name_en' => 'Office', 'name_ar' => 'مكتب', 'use' => 'standalone'])->effects['returns'][0]['errors'])->toHaveKey('use');

    $unit->call('addOption', 'type', ['name_en' => 'Office', 'name_ar' => 'مكتب', 'use' => 'units'])
        ->assertSet('type', Option::firstWhere('name_en', 'Office')->value);
    $unit->call('addOption', 'region', ['name_en' => 'Dora', 'name_ar' => 'الدورة', 'group' => 'south'])->assertNotFound();

    Livewire::test('pages::admin.property-form', ['property' => $this->building])
        ->call('addOption', 'type', ['name_en' => 'Shop', 'name_ar' => 'محل', 'use' => 'standalone'])->assertNotFound();
});

test('a service type added in the service form comes with its "Other" kind chosen, and kinds go under the chosen type', function () {
    Livewire::withQueryParams(['client' => (string) $this->client->id])->test('pages::admin.service-form')
        ->call('addOption', 'type', ['name_en' => 'Security', 'name_ar' => 'حراسة'])
        ->assertSet('subtype', Option::firstWhere('name_en', 'Security')->value.'.other')
        ->call('addOption', 'subtype', ['name_en' => 'Night guard', 'name_ar' => 'حارس ليلي'])
        ->set('next_on', now()->addMonth()->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    $service = Service::sole();
    expect($service->type->label())->toBe('Security')
        ->and($service->subtype->label())->toBe('Night guard')
        ->and($service->subtype->parent)->toBe($service->type->value);
    $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Night guard');
    $this->get(route('admin.services.index'))->assertOk()->assertSee('Night guard');
});

test('only admins add options, and only to the form\'s own lists', function () {
    foreach (['name', 'client_id', 'photo'] as $field) {
        Livewire::test('pages::admin.property-form')->call('addOption', $field, ['name_en' => 'x', 'name_ar' => 'س'])->assertNotFound();
    }

    $form = Livewire::test('pages::admin.property-form');
    $this->admin->forceFill(['role' => 'client'])->save();
    $this->actingAs($this->admin->fresh());
    $form->call('addOption', 'neighborhood', ['name_en' => 'Badaro', 'name_ar' => 'بدارو'])->assertForbidden();
    expect(Options::all(OptionList::Neighborhood))->toHaveCount(0);
});

test('people who are not admins, and filters, get no "Add option"', function () {
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-picker=', false)->assertDontSee('data-picker-add', false);

    Property::factory()->unitOf($this->building, $this->client)->create();
    $extra = collect(range(1, 4))->each(fn (int $i) => Option::add(OptionList::MaintenanceCategory, ['name_en' => "Extra {$i}", 'name_ar' => "إضافي {$i}"]));
    // More than six categories: a picker instead of buttons.
    $this->actingAs($this->client)->get(route('maintenance.create'))->assertOk()
        ->assertSee('data-picker="category"', false)->assertSee('Extra 4')->assertDontSee('data-picker-add', false);
});
