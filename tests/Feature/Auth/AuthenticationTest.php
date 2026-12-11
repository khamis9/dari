<?php

use App\Models\User;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can login by phone', function () {
    $user = User::factory()->client()->create(['phone' => '03123456']);

    $response = $this->post(route('login.store'), [
        'login' => '03123456',
        'password' => 'password',
    ]);

    $response->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

test('lebanese phones in any format log in the same user', function (string $typed) {
    $user = User::factory()->client()->create(['phone' => '03 123 456']);

    $this->post(route('login.store'), [
        'login' => $typed,
        'password' => 'password',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
})->with([
    'national' => '03123456',
    'national spaced' => '03 123 456',
    'no leading zero' => '3123456',
    'plus 961' => '+961 3 123 456',
    '961 prefix' => '961-3-123-456',
    '00961' => '009613123456',
    'arabic digits' => '٠٣١٢٣٤٥٦',
]);

test('phones are stored in national format', function (string $typed, string $stored) {
    expect(User::factory()->create(['phone' => $typed])->phone)->toBe($stored);
})->with([
    ['03 123 456', '03123456'],
    ['3123456', '03123456'],
    ['+961 3 123 456', '03123456'],
    ['009613123456', '03123456'],
    ['+961 70 123 456', '70123456'],
    ['01 234 567', '01234567'],
]);

test('phones convert to international format for whatsapp', function () {
    expect(User::toInternationalPhone('03 123 456'))->toBe('9613123456')
        ->and(User::toInternationalPhone('+961 70 123 456'))->toBe('96170123456')
        ->and(User::factory()->make(['phone' => '03123456'])->whatsappPhone())->toBe('9613123456');
});

test('password reset routes are disabled', function () {
    $this->get('/forgot-password')->assertNotFound();
    $this->get('/reset-password/token')->assertNotFound();
});

test('users can login by username', function () {
    $user = User::factory()->client()->create(['username' => 'maya']);

    $response = $this->post(route('login.store'), [
        'login' => 'maya',
        'password' => 'password',
    ]);

    $response->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

test('username login is case insensitive', function () {
    $user = User::factory()->client()->create(['username' => 'Maya']);

    $this->post(route('login.store'), [
        'login' => 'MAYA',
        'password' => 'password',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

test('users without an email can login', function () {
    $user = User::factory()->client()->create(['email' => null, 'username' => 'noemail']);

    $this->post(route('login.store'), [
        'login' => 'noemail',
        'password' => 'password',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'login' => $user->username,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors('login');

    $this->assertGuest();
});

test('users can not authenticate with an unknown phone or username', function (string $login) {
    User::factory()->create();

    $this->post(route('login.store'), [
        'login' => $login,
        'password' => 'password',
    ])->assertSessionHasErrors('login');

    $this->assertGuest();
})->with(['unknown phone' => '70999999', 'unknown username' => 'nobody']);

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});
