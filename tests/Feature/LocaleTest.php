<?php

use App\Models\User;

test('guests can switch language and it is kept in the session', function () {
    $this->post(route('locale.update'), ['locale' => 'ar'])->assertRedirect();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('lang="ar"', false);
});

test('switching language sets a cookie that survives logout', function () {
    $this->post(route('locale.update'), ['locale' => 'ar'])->assertPlainCookie('locale', 'ar');

    // New session (as after logout): only the cookie remains. It is not encrypted (error pages read it).
    $this->flushSession()
        ->withUnencryptedCookie('locale', 'ar')
        ->get(route('login'))
        ->assertSee('dir="rtl"', false);
});

test('english pages are ltr', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('dir="ltr"', false);
});

test('logged in users save their language on the user', function () {
    $user = User::factory()->client()->create();

    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'ar']);

    expect($user->fresh()->locale)->toBe('ar');

    $this->get('/my')->assertSee('dir="rtl"', false);
});

test('unsupported languages are rejected', function () {
    $this->post(route('locale.update'), ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');
});

test('7-digit numbers get a leading 0, including landlines', function () {
    expect(User::normalizePhone('+961 1 234 567'))->toBe('01234567')
        ->and(User::normalizePhone('+961 3 123 456'))->toBe('03123456')
        ->and(User::normalizePhone('01 234 567'))->toBe('01234567');
});
