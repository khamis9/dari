<?php

use App\Models\User;

test('admin goes to /admin after login', function () {
    User::factory()->admin()->create(['username' => 'boss']);

    $this->post(route('login.store'), ['login' => 'boss', 'password' => 'password'])
        ->assertRedirect('/admin');
});

test('owner goes to /my after login', function () {
    User::factory()->client()->create(['username' => 'maya']);

    $this->post(route('login.store'), ['login' => 'maya', 'password' => 'password'])
        ->assertRedirect('/my');
});

test('/dashboard sends each role to its own home', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dashboard'))
        ->assertRedirect('/admin');

    $this->actingAs(User::factory()->client()->create())
        ->get(route('dashboard'))
        ->assertRedirect('/my');
});

test('logged in users opening the login page are sent to their home', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('login'))
        ->assertRedirect('/admin');

    $this->actingAs(User::factory()->client()->create())
        ->get(route('login'))
        ->assertRedirect('/my');
});

test('admin can open /admin but not /my', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin')->assertOk();
    $this->get('/my')->assertForbidden();
});

test('owner can open /my but not /admin', function () {
    $this->actingAs(User::factory()->client()->create());

    $this->get('/my')->assertOk();
    $this->get('/admin')->assertForbidden();
});

test('guests are redirected to the login page from both areas', function () {
    $this->get('/admin')->assertRedirect(route('login'));
    $this->get('/my')->assertRedirect(route('login'));
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
