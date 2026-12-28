<?php

use App\Models\Property;
use App\Models\User;
use App\Support\DialCountries;
use Livewire\Livewire;

/*
| Every phone field has a country picker (resources/js/phone.js). It sends a Lebanese number as typed and any
| other as "+code number", so storage is unchanged; the server checks the length for the number's country.
*/

test('every country has a dial code and a name in both languages', function (string $locale) {
    app()->setLocale($locale);
    $countries = collect(DialCountries::all());

    expect($countries->count())->toBeGreaterThan(200)
        ->and($countries->every(fn (array $c) => is_string($c['name']) && $c['name'] !== '' && $c['code'] !== ''))->toBeTrue()
        ->and($countries->firstWhere('iso', 'LB')['code'])->toBe('961')
        ->and(array_keys(trans('dial-countries')))->toBe(array_keys(config('dial_countries')));
})->with(['en', 'ar']);

test('the country is read from the number, shared codes by area code', function (string $digits, ?string $iso) {
    expect(DialCountries::forNumber($digits))->toBe($iso);
})->with([
    ['96551234567', 'KW'],
    ['33612345678', 'FR'],
    ['12025550123', 'US'],
    ['18765550123', 'JM'],
    ['79161234567', 'RU'],
    ['77011234567', 'KZ'],
    ['9991234567', null],
    'Israel is not in the list' => ['972501234567', null],
]);

test('a number of the right length for its country is accepted and stored as before', function (string $typed, string $stored) {
    expect(DialCountries::lengthError($typed))->toBeNull()
        ->and(User::normalizePhone($typed))->toBe($stored);
})->with([
    'Lebanese mobile' => ['70 123 456', '70123456'],
    'Lebanese with its 0' => ['03 123 456', '03123456'],
    'Lebanese without its 0' => ['3 123 456', '03123456'],
    'Kuwait' => ['+965 5123 4567', '96551234567'],
    'France' => ['+33 612345678', '33612345678'],
    'United States' => ['+1 2025550123', '12025550123'],
]);

test('a wrong length is refused with a message naming the country', function (string $typed, string $message) {
    $error = str_replace(["\u{2066}", "\u{2069}"], '', (string) DialCountries::lengthError($typed));

    expect($error)->toBe($message);
})->with([
    'Lebanon, too short' => ['70 123', 'Lebanon numbers need 7 or 8 digits after +961.'],
    'Lebanon, too long' => ['70 123 4567', 'Lebanon numbers need 7 or 8 digits after +961.'],
    'France, too long' => ['+33 6 12 34 56 789', 'France numbers need 9 digits after +33.'],
    'shared code' => ['+1 202 555', 'Numbers starting with +1 need 10 digits after the code.'],
    'no such code' => ['+999 1234567', 'Enter a valid phone number.'],
]);

test('each form with a phone field shows the picker and the length message', function (string $page, array $set, string $field) {
    $this->actingAs(User::factory()->admin()->create());
    $building = Property::factory()->create();

    $component = Livewire::test($page, $page === 'pages::admin.property-form' ? ['building' => $building] : ($page === 'building-contacts' ? ['building' => $building] : []));

    if ($page === 'building-contacts') {
        $component->call('edit', $field === 'unionPhone' ? 'union' : 'concierge');
    }

    foreach ($set as $property => $value) {
        $component->set($property, $value);
    }

    $component->assertSeeHtml('data-test="phone-input"')
        ->set($field, '+965 123')
        ->call(match ($field) {
            'conciergePhone' => 'saveConcierge', 'unionPhone' => 'saveUnion', default => 'save'
        })
        ->assertHasErrors([$field])
        ->assertSee('Kuwait numbers need');
})->with([
    'client' => ['pages::admin.client-form', [], 'phone'],
    'tenant' => ['pages::admin.tenant-form', [], 'phone'],
    'admin' => ['pages::settings.admin-form', [], 'phone'],
    'client in the property form' => ['pages::admin.property-form', ['clientMode' => 'new'], 'client_phone'],
    'tenant in the lease form' => ['pages::admin.lease-form', ['tenantMode' => 'new'], 'tenant_phone'],
    'concierge' => ['building-contacts', [], 'conciergePhone'],
    'owners\' union responsible' => ['building-contacts', [], 'unionPhone'],
]);
