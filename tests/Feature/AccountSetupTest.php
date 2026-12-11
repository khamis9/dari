<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\AccountSetup;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| Users set their own password: a one-time setup link sent on WhatsApp, or a temporary password
| that must be replaced right after login. Several admins, the last active one protected.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Main Admin']);
});

/** The query string of a setup link, as [path, params]. */
function setupParts(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return [parse_url($url, PHP_URL_PATH), $query];
}

function setupUrlWith(string $url, array $changes): string
{
    [$path, $query] = setupParts($url);

    return url($path).'?'.http_build_query(array_merge($query, $changes));
}

/** Log in through the real login form, so the session is bound to the password hash. */
function loginAs(string $login, string $password): void
{
    test()->post(route('login.store'), ['login' => $login, 'password' => $password]);
}

test('the owner page offers "Send invite on WhatsApp" with the setup link, in the owner\'s language', function () {
    $owner = User::factory()->client()->invited()->create(['name' => 'Rami Haddad', 'phone' => '03123456', 'locale' => null]);
    $link = AccountSetup::newLink($owner);
    session()->flash('setup_link.'.$owner->id, $link);

    $this->actingAs($this->admin);
    $component = Livewire::test('pages::admin.client', ['client' => $owner])
        ->assertSee('Send invite on WhatsApp')
        ->assertSee('Invited');

    $wa = $component->get('inviteUrl');
    expect($wa)->toStartWith('https://wa.me/9613123456?text=')
        ->and(rawurldecode($wa))->toContain($link)
        ->toContain('مرحبًا Rami'); // no saved language: Arabic

    $owner->update(['locale' => 'en']);
    $wa = Livewire::test('pages::admin.client', ['client' => $owner])->call('sendSetupLink')->get('inviteUrl');
    expect(rawurldecode($wa))->toContain('Hello Rami')->toContain('valid for 7 days');
});

test('setup link: create your password, logged in, then the link is used up', function () {
    $owner = User::factory()->client()->invited()->create(['phone' => '03123456']);
    $link = AccountSetup::newLink($owner);

    $this->get($link)->assertOk()->assertSee('Create your password')->assertSee('At least 8 characters.');

    // At least 8 characters.
    $this->from($link)->post($link, ['password' => 'short'])->assertSessionHasErrors('password');
    $this->assertGuest();

    $this->post($link, ['password' => 'my-own-pass'])->assertRedirect('/my');
    $this->assertAuthenticatedAs($owner);

    $owner->refresh();
    expect($owner->accountStatus())->toBe('active')
        ->and($owner->setup_token)->toBeNull();

    // Single use: the same link now only asks to request a new one, and cannot set a password again.
    Auth::logout();
    $this->get($link)->assertOk()->assertSee('This link no longer works')->assertSee('Ask the building manager')->assertDontSee('name="password"', false);
    $this->post($link, ['password' => 'someone-else'])->assertOk()->assertSee('This link no longer works');
    $this->assertGuest();

    loginAs('03 123 456', 'my-own-pass');
    $this->assertAuthenticatedAs($owner);
});

test('setup link expires after 7 days', function () {
    $owner = User::factory()->client()->invited()->create();
    $link = AccountSetup::newLink($owner);

    $this->travel(7)->days();
    $this->travel(-1)->minutes();
    $this->get($link)->assertOk()->assertSee('Create your password');

    $this->travel(2)->minutes();
    $this->get($link)->assertOk()->assertSee('This link has expired')->assertDontSee('name="password"', false);
    $this->post($link, ['password' => 'my-own-pass'])->assertOk()->assertSee('This link has expired');

    $this->assertGuest();
    expect($owner->fresh()->accountStatus())->toBe('invited');
});

test('a tampered setup link is refused', function () {
    $owner = User::factory()->client()->invited()->create();
    $other = User::factory()->client()->invited()->create();
    $link = AccountSetup::newLink($owner);
    [$path, $query] = setupParts($link);

    // Another token, a later expiry, another user id, no signature: all refused.
    $this->get(setupUrlWith($link, ['token' => str_repeat('a', 48)]))->assertForbidden();
    $this->get(setupUrlWith($link, ['expires' => $query['expires'] + 86400]))->assertForbidden();
    $this->get(url(str_replace('/'.$owner->id, '/'.$other->id, $path)).'?'.http_build_query($query))->assertForbidden();
    $this->get(url($path).'?token='.$query['token'])->assertForbidden();
    $this->post(setupUrlWith($link, ['token' => str_repeat('a', 48)]), ['password' => 'my-own-pass'])->assertForbidden();

    $this->assertGuest();
    expect($owner->fresh()->accountStatus())->toBe('invited');
});

test('a new setup link kills older links, the old password and the user\'s sessions', function () {
    $owner = User::factory()->client()->create(['phone' => '03123456']);
    $oldLink = AccountSetup::newLink($owner);
    // Active with their own password, an older link still pending.
    $owner->forceFill(['password' => 'old-password', 'password_set_at' => now()])->save();

    // The owner is logged in here and on another device.
    loginAs('03123456', 'old-password');
    $this->get('/my')->assertOk();
    // Production keeps sessions in the database: those rows are deleted (tests use the array driver).
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin);
    Livewire::test('pages::admin.client', ['client' => $owner])
        ->call('sendSetupLink')
        ->assertSee('Send invite on WhatsApp');

    $owner->refresh();
    expect($owner->accountStatus())->toBe('invited')
        ->and(DB::table('sessions')->where('user_id', $owner->id)->exists())->toBeFalse();

    // The owner's session ends on its next request (any session driver: the password hash changed).
    Auth::logout();
    Auth::forgetGuards();
    $this->get('/my')->assertRedirect(route('login'));

    // Neither the old password nor an older link works.
    loginAs('03123456', 'old-password');
    $this->assertGuest();
    $this->get($oldLink)->assertSee('This link no longer works');
});

test('only the newest link works after several are sent', function () {
    $owner = User::factory()->client()->invited()->create();
    $first = AccountSetup::newLink($owner);
    $second = AccountSetup::newLink($owner->fresh());

    $this->get($first)->assertSee('This link no longer works');
    $this->get($second)->assertSee('Create your password');
});

test('temporary password: shown once, then the user must create their own before anything else', function () {
    $owner = User::factory()->client()->create(['phone' => '03123456']);
    $link = AccountSetup::newLink($owner);

    $this->actingAs($this->admin);
    $temporary = Livewire::test('pages::admin.client', ['client' => $owner])
        ->call('createTemporaryPassword')
        ->assertSee('Temporary password')
        ->get('temporaryPassword');
    expect($temporary)->toMatch('/^[a-z2-9]{10}$/');

    // Shown once: a fresh page does not show it again; the setup link stopped working.
    Livewire::test('pages::admin.client', ['client' => $owner])->assertDontSee($temporary);
    Auth::logout();
    $this->get($link)->assertSee('This link no longer works');

    loginAs('03123456', $temporary);
    $this->assertAuthenticatedAs($owner);
    $owner->refresh();

    // Every route leads to "Create your password".
    foreach (['/my', '/my/notifications', '/settings/profile', '/settings/security', '/dashboard', '/'] as $uri) {
        $this->get($uri)->assertRedirect(route('password.create'));
    }
    $this->get(route('password.create'))->assertOk()->assertSee('Create your password');
    $this->withHeaders(['X-Livewire' => 'true'])->postJson('/'.app('router')->getRoutes()->getByName('default-livewire.update')->uri(), [])->assertForbidden();

    // Not the temporary password again; at least 8 characters.
    $this->from(route('password.create'))->post(route('password.create.store'), ['password' => $temporary])->assertSessionHasErrors('password');
    $this->from(route('password.create'))->post(route('password.create.store'), ['password' => 'short'])->assertSessionHasErrors('password');

    $this->post(route('password.create.store'), ['password' => 'my-own-pass'])->assertRedirect('/my');
    $this->get('/my')->assertOk();
    expect($owner->fresh()->accountStatus())->toBe('active')
        ->and($owner->fresh()->must_change_password)->toBeFalse();

    Auth::logout();
    loginAs('03123456', $temporary);
    $this->assertGuest();
});

test('an admin with a temporary password is blocked from admin pages until done', function () {
    $other = User::factory()->admin()->create(['username' => 'second']);
    $temporary = AccountSetup::temporaryPassword($other);

    $this->post(route('login.store'), ['login' => 'second', 'password' => $temporary])->assertRedirect(route('password.create'));
    foreach (['/admin', '/admin/clients', '/settings/admins', '/settings/admins/create'] as $uri) {
        $this->get($uri)->assertRedirect(route('password.create'));
    }

    $this->post(route('password.create.store'), ['password' => 'Strong-pass-123'])->assertRedirect('/admin');
    $this->get('/admin')->assertOk();
});

test('admins page lists admins with Invited / Active / Deactivated, and an admin adds another with the invite flow', function () {
    User::factory()->admin()->invited()->create(['name' => 'Waiting Admin']);
    User::factory()->admin()->deactivated()->create(['name' => 'Old Admin']);
    User::factory()->client()->create(['name' => 'Some Owner']);

    $this->actingAs($this->admin);
    $this->get(route('admin.admins.index'))->assertOk()
        ->assertSee('Main Admin')->assertSee('Waiting Admin')->assertSee('Old Admin')->assertDontSee('Some Owner')
        ->assertSee('Invited')->assertSee('Active')->assertSee('Deactivated');

    $this->get(route('profile.edit'))->assertSee(route('admin.admins.index'));

    Livewire::test('pages::settings.admin-form')
        ->set('name', 'Nadia Khoury')
        ->set('phone', '70 123 456')
        ->set('username', '')
        ->call('save')
        ->assertHasNoErrors();

    $new = User::firstWhere('phone', '70123456');
    expect($new->role)->toBe(Role::Admin)
        ->and($new->accountStatus())->toBe('invited')
        ->and($new->username)->toBe('client70123456');

    Livewire::test('pages::settings.admin-form', ['admin' => $new])
        ->assertSet('inviteUrl', fn ($url) => str_starts_with($url, 'https://wa.me/96170123456?text='))
        ->assertSee('Send invite on WhatsApp');

    // Phone must be unique across all accounts.
    Livewire::test('pages::settings.admin-form')
        ->set('name', 'Copy')->set('phone', '70123456')
        ->call('save')
        ->assertHasErrors(['phone']);
});

test('the owners list shows Invited / Active', function () {
    User::factory()->client()->invited()->create(['name' => 'Invited Owner']);
    User::factory()->client()->create(['name' => 'Active Owner']);

    $this->actingAs($this->admin);
    $this->get(route('admin.clients.index'))->assertOk()
        ->assertSeeInOrder(['Active Owner', 'Active', 'Invited Owner', 'Invited']);
});

test('an admin deactivates another admin: logged out, cannot log in, no more links', function () {
    $other = User::factory()->admin()->create(['username' => 'second']);
    $pending = AccountSetup::newLink($other);
    $other->forceFill(['password' => 'second-pass', 'password_set_at' => now()])->save();

    // Logged in on their phone.
    loginAs('second', 'second-pass');
    $this->assertAuthenticatedAs($other);

    Auth::logout();
    $this->actingAs($this->admin);
    Livewire::test('pages::settings.admin-form', ['admin' => $other])
        ->call('deactivate')
        ->assertSee('This admin is deactivated.');

    expect($other->fresh()->accountStatus())->toBe('deactivated');

    // Their session is logged out on the next request.
    Auth::logout();
    Auth::forgetGuards();
    $this->actingAs($other->fresh());
    $this->get('/admin')->assertRedirect(route('login'));
    $this->assertGuest();

    loginAs('second', 'second-pass');
    $this->assertGuest();
    $this->get($pending)->assertSee('This link no longer works');
});

test('the last active admin cannot be deactivated', function () {
    User::factory()->admin()->deactivated()->create();

    $this->actingAs($this->admin);
    Livewire::test('pages::settings.admin-form', ['admin' => $this->admin])
        ->call('deactivate')
        ->assertSet('lastAdminBlocked', true)
        ->assertSee('This admin cannot be deactivated.');

    expect($this->admin->fresh()->isDeactivated())->toBeFalse();

    // With a second active admin, deactivating yourself works and logs you out.
    $second = User::factory()->admin()->create();
    Livewire::test('pages::settings.admin-form', ['admin' => $this->admin])
        ->call('deactivate')
        ->assertRedirect(route('login'));
    expect($this->admin->fresh()->isDeactivated())->toBeTrue();

    // Now the second one is the last.
    $this->actingAs($second);
    Livewire::test('pages::settings.admin-form', ['admin' => $second])
        ->call('deactivate')
        ->assertSet('lastAdminBlocked', true);
    expect($second->fresh()->isDeactivated())->toBeFalse();
});

test('admin pages: an owner id is 404, an admin id on the owner page is 404', function () {
    $owner = User::factory()->client()->create();
    $other = User::factory()->admin()->create();

    $this->actingAs($this->admin);
    $this->get(route('admin.admins.edit', $owner))->assertNotFound();
    $this->get(route('admin.clients.edit', $other))->assertNotFound();
});

test('your own admin page has no setup link or temporary password', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::settings.admin-form', ['admin' => $this->admin])
        ->assertDontSee('Send new setup link')
        ->call('sendSetupLink')
        ->assertForbidden();
});

test('owners cannot reach any of it', function () {
    $owner = User::factory()->client()->create();
    $other = User::factory()->client()->create();

    $this->actingAs($owner);
    $this->get(route('admin.admins.index'))->assertForbidden();
    $this->get(route('admin.admins.create'))->assertForbidden();
    $this->get(route('admin.admins.edit', $this->admin))->assertForbidden();
    $this->get(route('admin.clients.edit', $other))->assertForbidden();
    $this->get(route('profile.edit'))->assertOk()->assertDontSee(route('admin.admins.index'));

    Livewire::test('pages::admin.client', ['client' => $other])->assertForbidden();
    Livewire::test('pages::settings.admin-form', ['admin' => $this->admin])->assertForbidden();
    Livewire::test('pages::settings.admin-form')
        ->set('name', 'Sneaky')->set('phone', '71999888')
        ->call('save')
        ->assertForbidden();

    expect(User::where('phone', '71999888')->exists())->toBeFalse()
        ->and($this->admin->fresh()->setup_token)->toBeNull()
        ->and($this->admin->fresh()->isDeactivated())->toBeFalse();
});
