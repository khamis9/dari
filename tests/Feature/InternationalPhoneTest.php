<?php

use App\Models\Property;
use App\Models\User;
use App\Providers\FortifyServiceProvider;
use App\Support\AccountSetup;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| Many owners live abroad: a number typed with + or 00 and a country code other than 961 is stored
| as country code + number. Lebanese numbers keep their national format.
*/

dataset('foreign numbers', [
    'Kuwait' => ['+965 5123 4567', '96551234567', '+965 5123 4567'],
    'UAE' => ['+971 50 123 4567', '971501234567', '+971 50 123 4567'],
    'France' => ['+33 6 12 34 56 78', '33612345678', '+33 6 12 34 56 78'],
    'US' => ['+1 (202) 555-0123', '12025550123', '+1 202 555 0123'],
]);

test('a foreign number is stored with its country code, shown with + and used as-is on WhatsApp', function (string $typed, string $stored, string $shown) {
    $owner = User::factory()->client()->create(['phone' => $typed]);

    expect($owner->fresh()->phone)->toBe($stored)
        ->and(User::displayPhone($stored))->toBe($shown)
        ->and($owner->whatsappPhone())->toBe($stored)
        ->and(WhatsApp::link($owner, 'Hi'))->toBe("https://wa.me/{$stored}?text=Hi");

    // Normalizing again changes nothing.
    expect(User::normalizePhone($stored))->toBe($stored)
        ->and(User::normalizePhone($shown))->toBe($stored);
})->with('foreign numbers');

test('a foreign owner logs in however the number is typed', function (string $typed, string $stored, string $shown) {
    $owner = User::factory()->client()->create(['phone' => $typed]);

    $ways = [
        $typed,
        $shown,
        $stored,
        '+'.$stored,
        '00'.$stored,
        '00 '.substr($shown, 1),
        str_replace(' ', '-', $shown),
        "\u{200E}".$shown."\u{200F}", // copied from WhatsApp or Arabic text
        strtr('+'.$stored, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']),
    ];

    foreach ($ways as $way) {
        $this->post(route('login.store'), ['login' => $way, 'password' => 'password']);
        $this->assertAuthenticatedAs($owner);
        expect(FortifyServiceProvider::throttleLogin($way))->toBe($stored);

        auth()->logout();
        $this->flushSession();
        cache()->flush(); // the login rate limiter
    }
})->with('foreign numbers');

test('the admin adds a foreign owner, sees the number with +, and saving again keeps it', function (string $typed, string $stored, string $shown) {
    $this->actingAs(User::factory()->admin()->create());
    $building = Property::factory()->create();

    Livewire::test('pages::admin.property-form', ['building' => $building])
        ->set('name', '3B')->set('area', '120')
        ->set('clientMode', 'new')->set('client_name', 'Far Away')->set('client_phone', $typed)
        ->call('save')
        ->assertHasNoErrors();

    $owner = User::firstWhere('phone', $stored);
    expect($owner)->not->toBeNull();

    Livewire::test('pages::admin.client-form', ['client' => $owner])
        ->assertSet('phone', $shown)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('phone', $shown);
    $invite = Livewire::test('pages::admin.client', ['client' => $owner])
        ->call('sendSetupLink')
        ->get('inviteUrl');

    expect($owner->fresh()->phone)->toBe($stored)
        ->and($invite)->toStartWith("https://wa.me/{$stored}?text=")
        ->and(rawurldecode($invite))->toContain($shown);

    $this->get(route('admin.clients.index'))->assertSee($shown);

    $apartment = Property::firstWhere('owner_id', $owner->id);
    $this->get(route('admin.properties.show', $apartment))->assertSee($shown);
    expect(WhatsApp::reminderUrl($apartment))->toStartWith("https://wa.me/{$stored}?text=");
})->with('foreign numbers');

test('the same foreign number cannot be used twice, however it is typed', function () {
    User::factory()->client()->create(['phone' => '+965 5123 4567']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::settings.admin-form')
        ->set('name', 'Copy')->set('phone', '0096551234567')
        ->call('save')
        ->assertHasErrors(['phone']);
});

test('Lebanese numbers keep their format, with or without the country code', function (string $typed, string $stored) {
    expect(User::normalizePhone($typed))->toBe($stored)
        ->and(User::isForeignPhone($stored))->toBeFalse()
        ->and(User::editablePhone($stored))->toBe($stored)
        ->and(User::toInternationalPhone($typed))->toBe('961'.ltrim($stored, '0'));
})->with([
    ['03 123 456', '03123456'],
    ['+961 3 123 456', '03123456'],
    ['00961 3 123 456', '03123456'],
    ['961 3 123456', '03123456'],
    ['+961 (0)3 123 456', '03123456'],
    ['+961 70 123 456', '70123456'],
    ['70 123 456', '70123456'],
    ['01 234 567', '01234567'],
]);

test('the trunk zero in brackets is dropped from a foreign number', function () {
    expect(User::normalizePhone('+33 (0)6 12 34 56 78'))->toBe('33612345678');
});

test('a foreign number that is too short is refused', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::settings.admin-form')
        ->set('name', 'Short')->set('phone', '+70 123 456')
        ->call('save')
        ->assertHasErrors(['phone']);
});

test('every phone field has the hint', function () {
    $hint = 'Lebanese number, or international with + and country code';
    $this->get(route('login'))->assertSee($hint);

    $this->actingAs(User::factory()->admin()->create());
    $owner = User::factory()->client()->create();

    $this->get(route('admin.clients.edit', $owner))->assertSee($hint);
    $this->get(route('admin.admins.create'))->assertSee($hint);
    Livewire::test('pages::admin.property-form', ['building' => Property::factory()->create()])
        ->set('clientMode', 'new')
        ->assertSee($hint);
});

test('the migration drops the 00 from foreign numbers stored before', function () {
    $insert = fn (string $phone) => DB::table('users')->insertGetId([
        'name' => 'Old', 'username' => 'old'.$phone, 'phone' => $phone, 'password' => 'x', 'role' => 'client',
    ]);
    $foreign = $insert('0096551234567');
    $taken = $insert('0033612345678');
    $insert('33612345678');
    $lebanese = $insert('03123456');

    (require database_path('migrations/2026_12_10_000002_store_foreign_phones_without_00.php'))->up();

    $phone = fn (int $id) => DB::table('users')->where('id', $id)->value('phone');
    expect($phone($foreign))->toBe('96551234567')
        ->and($phone($taken))->toBe('0033612345678')
        ->and($phone($lebanese))->toBe('03123456');
});

test('an admin reactivates a deactivated admin, who gets back in with a new setup link', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create(['username' => 'second', 'phone' => '+965 5123 4567']);
    AccountSetup::deactivate($other);

    $this->actingAs($admin);
    $component = Livewire::test('pages::settings.admin-form', ['admin' => $other])
        ->assertSee('Reactivate admin')
        ->call('reactivate')
        ->assertDontSee('This admin is deactivated.')
        ->assertSee('Send invite on WhatsApp');

    expect($other->fresh()->accountStatus())->toBe('invited');

    $invite = $component->get('inviteUrl');
    expect($invite)->toStartWith('https://wa.me/96551234567?text=');
    preg_match('/https?:\/\/\S+setup\S+/', rawurldecode(explode('?text=', $invite)[1]), $m);

    auth()->logout();

    // The password from before no longer works; the link creates a new one.
    $this->post(route('login.store'), ['login' => 'second', 'password' => 'password']);
    $this->assertGuest();
    $this->post($m[0], ['password' => 'Strong-pass-123'])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($other);
});

test('reactivating an admin who is already active leaves their password alone', function () {
    $other = User::factory()->admin()->create();
    $password = $other->password;

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::settings.admin-form', ['admin' => $other])
        ->assertDontSee('Reactivate admin')
        ->call('reactivate')
        ->assertSet('inviteUrl', null);

    expect($other->fresh()->password)->toBe($password);
});

test('owners cannot reactivate an admin', function () {
    $deactivated = User::factory()->admin()->deactivated()->create();

    $this->actingAs(User::factory()->client()->create());
    Livewire::test('pages::settings.admin-form', ['admin' => $deactivated])->assertForbidden();

    expect($deactivated->fresh()->isDeactivated())->toBeTrue();
});
