<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    Route::livewire('settings/security', 'pages::settings.security')
        ->name('security.edit');
});

// Admins (Settings > Admins): add other admins with the invite flow, deactivate them.
Route::middleware(['auth', 'role:admin'])->group(function () {
    // Which notifications this admin gets.
    Route::livewire('settings/notifications', 'pages::settings.notifications')->name('admin.notification-settings.edit');

    Route::livewire('settings/admins', 'pages::settings.admins')->name('admin.admins.index');
    Route::livewire('settings/admins/create', 'pages::settings.admin-form')->name('admin.admins.create');
    Route::livewire('settings/admins/{admin}', 'pages::settings.admin-form')->name('admin.admins.edit');
});
