<?php

use App\Enums\OptionList;
use App\Models\Option;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Support\Options;
use Livewire\Livewire;

/*
| Settings > Options: the lists admins add to, rename, reorder and hide, and those whose names only can change.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->client = User::factory()->client()->create();
    $this->actingAs($this->admin);
});

function optionPage(OptionList $list, ?string $parent = null)
{
    return Livewire::test('pages::settings.option-list', ['list' => $list, 'parent' => $parent]);
}

function codes(OptionList $list, ?string $parent = null): array
{
    return Options::all($list, $parent)->pluck('value')->all();
}

test('the page lists every list, in Settings, for admins only', function () {
    $this->get(route('admin.options.index'))->assertOk()
        ->assertSeeInOrder(['Lists you manage', 'Service types', 'Maintenance categories', 'Property types', 'Regions', 'Cadastral areas', 'Neighborhoods', 'Names you can change', 'Maintenance statuses', 'How often a service repeats', 'Contract types']);
    $this->get(route('profile.edit'))->assertSee(route('admin.options.index'));

    foreach (OptionList::cases() as $list) {
        $parent = $list === OptionList::ServiceSubtype ? 'caring' : null;
        $this->get(route('admin.options.show', array_filter([$list->value, $parent])))->assertOk();
    }
    $this->get(route('admin.options.show', 'colors'))->assertNotFound();
    $this->get(route('admin.options.show', 'service_subtype'))->assertNotFound();
    $this->get(route('admin.options.show', ['service_subtype', 'nothing']))->assertNotFound();
    $this->get(route('admin.options.show', ['region', 'caring']))->assertNotFound();

    foreach ([User::factory()->client()->create(), User::factory()->tenant()->create(), User::factory()->concierge()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.options.index'))->assertForbidden();
        $this->get(route('admin.options.show', 'region'))->assertForbidden();
        $this->get(route('profile.edit'))->assertDontSee(route('admin.options.index'));
    }
});

test('every action checks again that it is an admin', function (string $action, array $arguments) {
    $page = optionPage(OptionList::Neighborhood);
    $id = Option::add(OptionList::Neighborhood, ['name_en' => 'Badaro', 'name_ar' => 'بدارو'])->id;
    if ($action === 'save') {
        $page->set('name_en', 'New')->set('name_ar', 'جديد');
    }

    $this->admin->forceFill(['role' => 'client'])->save();
    $this->actingAs($this->admin->fresh());

    $page->call($action, ...array_map(fn ($a) => $a === 'id' ? $id : $a, $arguments))->assertForbidden();
    expect(Option::where('list', OptionList::Neighborhood)->get())->toHaveCount(1)->first()->isHidden()->toBeFalse();
})->with([
    'add' => ['add', []], 'save' => ['save', []], 'edit' => ['edit', ['id']], 'move' => ['move', ['id', 0]],
    'shift' => ['shift', ['id', 1]], 'hide' => ['toggle', ['id']], 'delete' => ['confirmDelete', ['id']],
]);

test('an option is added at the end with both names, and a name already in the list is refused', function () {
    $page = optionPage(OptionList::Neighborhood)->call('add')->call('save')->assertHasErrors(['name_en', 'name_ar'])
        ->set('name_en', '  Badaro ')->set('name_ar', 'بدارو')->call('save')->assertHasNoErrors()
        ->call('add')->assertSet('name_en', '')
        ->set('name_en', 'badaro')->set('name_ar', 'حي آخر')->call('save')->assertHasErrors('name_en')->assertSee('This name is in the list already.');

    $badaro = Options::all(OptionList::Neighborhood)->sole();
    expect($badaro->name_en)->toBe('Badaro')->and($badaro->label('ar'))->toBe('بدارو');

    // Hidden: said so.
    $page->call('toggle', $badaro->id)->call('save')->assertHasErrors('name_en')->assertSee('but hidden');
});

test('renaming changes the name everywhere and keeps the code its records hold', function () {
    $building = Property::factory()->create(['region' => 'metn']);
    $metn = Options::find(OptionList::Region, 'metn');

    optionPage(OptionList::Region)->call('edit', $metn->id)->assertSet('name_en', 'Metn')->assertSet('group', 'mount_lebanon')
        ->set('name_en', 'Matn')->call('save')->assertHasNoErrors();

    expect($building->fresh()->region->label())->toBe('Matn')->and($building->fresh()->getRawOriginal('region'))->toBe('metn');
    $this->get(route('admin.buildings.show', $building))->assertSee('Matn');
});

test('a region stays under a governorate, and one moved to another goes last there', function () {
    $page = optionPage(OptionList::Region)->call('add')->set('name_en', 'Dora')->set('name_ar', 'الدورة')
        ->call('save')->assertHasErrors('group')
        ->set('group', 'nowhere')->call('save')->assertHasErrors('group')
        ->set('group', 'mount_lebanon')->call('save')->assertHasNoErrors();

    $dora = Option::firstWhere('name_en', 'Dora');
    $all = codes(OptionList::Region);
    expect($all[array_search('jbeil', $all, true) + 1])->toBe($dora->value);

    $page->call('edit', $dora->id)->set('group', 'beirut')->call('save')->assertHasNoErrors();
    expect(array_slice(codes(OptionList::Region), 0, 2))->toBe(['beirut', $dora->value]);
});

test('options are reordered by dragging and with the arrows, and forms follow', function () {
    $page = optionPage(OptionList::PropertyType);
    $id = fn (string $value) => Options::find(OptionList::PropertyType, $value)->id;

    $page->call('move', $id('commercial'), 0);
    expect(codes(OptionList::PropertyType))->toBe(['commercial', 'apartment', 'chalet', 'villa']);
    $page->call('shift', $id('villa'), -1)->call('shift', $id('commercial'), 1);
    expect(codes(OptionList::PropertyType))->toBe(['apartment', 'commercial', 'villa', 'chalet']);

    expect(Livewire::test('pages::admin.property-form')->instance()->types()->pluck('value')->all())
        ->toBe(['building', 'apartment', 'commercial', 'villa', 'chalet']);
});

test('a used option can be hidden but not deleted: it leaves the forms, and records keep it', function () {
    $villa = Property::factory()->standalone($this->client)->create(['region' => 'tyre']);
    $tyre = Options::find(OptionList::Region, 'tyre');

    $page = optionPage(OptionList::Region)->assertSee('Used once');
    $page->call('confirmDelete', $tyre->id)->assertForbidden();

    optionPage(OptionList::Region)->call('toggle', $tyre->id);
    expect($tyre->fresh()->isHidden())->toBeTrue()
        ->and(Livewire::test('pages::admin.property-form')->instance()->choices('region')->pluck('value'))->not->toContain('tyre');

    // The villa keeps showing it and can be saved; a new property cannot take it.
    $this->get(route('admin.properties.show', $villa))->assertSee('Tyre');
    Livewire::test('pages::admin.property-form', ['property' => $villa->fresh()])->set('notes', 'Gate code')->call('save')->assertHasNoErrors();
    expect($villa->fresh()->region->value)->toBe('tyre');
    Livewire::test('pages::admin.property-form')->set('name', 'Block C')->set('region', 'tyre')->call('save')->assertHasErrors('region');

    optionPage(OptionList::Region)->call('toggle', $tyre->id);
    expect($tyre->fresh()->isHidden())->toBeFalse();
});

test('an unused option can be deleted, a service type with its kinds', function () {
    $type = Option::add(OptionList::ServiceType, ['name_en' => 'Security', 'name_ar' => 'حراسة']);
    // Usable at once: it comes with "Other".
    expect(Options::all(OptionList::ServiceSubtype, $type->value)->map->label()->all())->toBe(['Other']);

    optionPage(OptionList::ServiceSubtype, $type->value)->call('add')->set('name_en', 'Night guard')->set('name_ar', 'حارس ليلي')->call('save')->assertHasNoErrors();
    $guard = Options::all(OptionList::ServiceSubtype, $type->value)->last();
    expect(strlen($guard->value))->toBeLessThanOrEqual(30);

    $service = Service::create(['client_id' => $this->client->id, 'subtype' => $guard->value, 'frequency' => 'monthly']);
    expect($service->fresh())->type->label()->toBe('Security')->displayTitle()->toBe('Night guard');
    optionPage(OptionList::ServiceType)->call('confirmDelete', $type->id)->assertForbidden();

    $service->delete();
    optionPage(OptionList::ServiceType)->call('confirmDelete', $type->id)->call('delete');
    expect(Option::where('value', 'like', "{$type->value}%")->exists())->toBeFalse();
});

test('deleting asks again whether something started using it', function () {
    $area = Option::add(OptionList::CadastralArea, ['name_en' => 'Mazraa', 'name_ar' => 'المزرعة']);
    $page = optionPage(OptionList::CadastralArea)->call('confirmDelete', $area->id);
    Property::factory()->create(['cadastral_area' => $area->value]);

    $page->call('delete')->assertForbidden();
    expect($area->fresh())->not->toBeNull();
});

test('options the app uses by name are renamed only, and the last visible one of a list cannot be hidden', function () {
    foreach ([[OptionList::ServiceType, 'follow_up', null], [OptionList::ServiceSubtype, 'caring.cleaning', 'caring'], [OptionList::PropertyType, 'apartment', null]] as [$list, $value, $parent]) {
        optionPage($list, $parent)->call('toggle', Options::find($list, $value)->id)->assertForbidden();
        expect(Options::find($list, $value)->isHidden())->toBeFalse();
    }

    $categories = Options::all(OptionList::MaintenanceCategory);
    $page = optionPage(OptionList::MaintenanceCategory);
    $categories->take(3)->each(fn (Option $o) => $page->call('toggle', $o->id));
    $page->call('toggle', $categories->last()->id)->assertForbidden();
});

test('lists behind calculations and steps: names change, nothing is added, moved, hidden or deleted', function (OptionList $list) {
    $first = Options::all($list)->first();

    optionPage($list)->assertDontSee('data-test="add-option"', false)->assertDontSee('data-test="toggle"', false)
        ->call('edit', $first->id)->set('name_en', 'Renamed')->set('name_ar', 'اسم جديد')->call('save')->assertHasNoErrors();
    expect(Options::find($list, $first->value)->label())->toBe('Renamed');

    $count = Options::all($list)->count();
    optionPage($list)->call('add')->assertNotFound();
    optionPage($list)->set('name_en', 'More')->set('name_ar', 'المزيد')->call('save')->assertNotFound();
    optionPage($list)->call('move', $first->id, 1)->assertNotFound();
    optionPage($list)->call('toggle', $first->id)->assertForbidden();
    optionPage($list)->call('confirmDelete', $first->id)->assertForbidden();
    expect(Options::all($list)->count())->toBe($count);
})->with(fn () => OptionList::fixed());

test('an option of another list cannot be reached from a list\'s page', function () {
    optionPage(OptionList::Region)->call('edit', Options::find(OptionList::PropertyType, 'villa')->id)->assertNotFound();
});

test('a name missing in one language is flagged until it is filled in', function () {
    $area = Option::create(['list' => OptionList::CadastralArea, 'value' => 'xabcdefgh', 'name_ar' => 'المزرعة']);

    expect($area->label())->toBe('المزرعة');
    $this->get(route('admin.options.index'))->assertSee('1 name missing');
    optionPage(OptionList::CadastralArea)->assertSee('English name missing')
        ->call('edit', $area->id)->set('name_en', 'Mazraa')->call('save')->assertHasNoErrors()->assertDontSee('English name missing');
});
