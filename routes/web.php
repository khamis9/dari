<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Language switch: works for guests (session) and logged-in users (saved on the user).
Route::post('locale', LocaleController::class)->name('locale.update');

Route::middleware('auth')->group(function () {
    // Kept because the starter kit links to it: send everyone to their own home.
    Route::get('dashboard', fn () => redirect()->to(Auth::user()->homePath()))->name('dashboard');

    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::livewire('/', 'pages::admin.home')->name('admin.home');
        Route::livewire('buildings/create', 'pages::admin.building-form')->name('admin.buildings.create');
        Route::livewire('buildings/{building}', 'pages::admin.building')->name('admin.buildings.show');
        Route::livewire('buildings/{building}/edit', 'pages::admin.building-form')->name('admin.buildings.edit');
        Route::livewire('buildings/{building}/apartments/create', 'pages::admin.apartment-form')->name('admin.apartments.create');
        Route::livewire('apartments/{apartment}', 'pages::admin.apartment')->name('admin.apartments.show');
        Route::livewire('apartments/{apartment}/edit', 'pages::admin.apartment-form')->name('admin.apartments.edit');
        Route::livewire('apartments/{apartment}/payments/create', 'pages::admin.payment-form')->name('admin.payments.create');
        Route::livewire('payments/{payment}/edit', 'pages::admin.payment-form')->name('admin.payments.edit');
        Route::livewire('buildings/{building}/expenses/create', 'pages::admin.expense-form')->name('admin.expenses.create');
        Route::livewire('expenses/{expense}', 'pages::admin.expense')->name('admin.expenses.show');
        Route::livewire('expenses/{expense}/edit', 'pages::admin.expense-form')->name('admin.expenses.edit');
        Route::livewire('owners', 'pages::admin.owners')->name('admin.owners.index');
        Route::livewire('owners/{owner}/edit', 'pages::admin.owner-form')->name('admin.owners.edit');
    });

    Route::middleware('role:owner')->prefix('my')->group(function () {
        Route::view('/', 'owner.home')->name('owner.home');
    });
});

require __DIR__.'/settings.php';
