<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Livewire\Component;
use Livewire\Livewire;

/*
| x-picker, the one dropdown of the app: what the server draws. The browser side is resources/js/picker.js.
*/

class PickerTestForm extends Component
{
    public string $color = 'g';

    public function render(): string
    {
        return <<<'BLADE'
            <div><x-picker wire:model="color" label="Color" placeholder="Pick one" description="Any" required
                :options="[['value' => 'r', 'label' => 'Red', 'group' => 'Warm'], ['value' => 'g', 'label' => 'Green & co', 'detail' => 'Cold', 'search' => 'أخضر']]" /></div>
            BLADE;
    }
}

test('no view opens the browser\'s own list', function () {
    $views = collect(File::allFiles(resource_path('views')))->filter(fn ($file) => preg_match('/<select\b|<flux:select\b|<datalist\b/', $file->getContents()) === 1);

    expect($views->map->getRelativePathname()->values()->all())->toBe([]);
});

test('it is a labelled combobox showing the current choice, and carries its options to the page', function () {
    $html = Livewire::test(PickerTestForm::class)
        ->assertSeeInOrder(['role="combobox"', 'aria-haspopup="dialog"', 'aria-expanded="false"', 'aria-labelledby="picker-color-label"', 'aria-describedby="picker-color-description picker-color-error"', 'aria-required="true"'], false)
        ->assertSee('role="listbox"', false)->assertSee('aria-live="polite"', false)
        ->assertDontSee('data-picker-add', false)
        ->html();

    preg_match('/data-options="([^"]*)"/', $html, $m);
    expect(json_decode(html_entity_decode($m[1], ENT_QUOTES), true))->toBe([
        ['value' => 'r', 'label' => 'Red', 'group' => 'Warm'],
        ['value' => 'g', 'label' => 'Green & co', 'detail' => 'Cold', 'search' => 'أخضر'],
    ]);

    Livewire::test(PickerTestForm::class)->set('color', '')->assertSee('Pick one');
});

test('an error is shown under the field and tied to it', function () {
    $html = Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.property-form')
        ->set('name', 'Block C')->call('save')->assertHasErrors('region')->html();

    expect($html)->toMatch('/id="picker-region"[^>]*aria-describedby="picker-region-error"[^>]*aria-invalid="true"/s')
        ->toMatch('/id="picker-region-error"[^>]*>.*?The Region field is required/s');
});

test('the choices that were dropdowns are pickers on every form', function (string $page, array $fields) {
    $admin = User::factory()->admin()->create();
    $building = Property::factory()->create();
    Property::factory()->unitOf($building, User::factory()->client()->create())->create();
    User::factory()->tenant()->create();

    $response = $this->actingAs($admin)->get(str_replace('{building}', (string) $building->id, $page))->assertOk();
    foreach ($fields as $field) {
        $response->assertSee('data-picker="'.$field.'"', false);
    }
})->with([
    'building' => ['/admin/properties/create', ['type', 'region', 'neighborhood', 'cadastral_area']],
    'dashboard' => ['/admin/dashboard', ['region', 'client']],
    'service' => ['/admin/services/create', ['type', 'subtype', 'frequency']],
    'lease' => ['/admin/rentals/create', ['property_id', 'tenant_id', 'frequency_months']],
]);
