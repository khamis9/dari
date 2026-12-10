<?php

use App\Http\Controllers\AnnouncementPhotoController;
use App\Http\Controllers\Auth\CreatePasswordController;
use App\Http\Controllers\Auth\SetupPasswordController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\OpenNotificationController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Start page of the installed app: each user's own home, or the login page.
Route::get('/', fn () => Auth::check() ? redirect()->to(Auth::user()->homePath()) : redirect()->route('login'))->name('home');

// Web app manifest for "Add to Home Screen", in the current language.
Route::get('manifest.webmanifest', ManifestController::class)->name('manifest');

// Language switch: works for guests (session) and logged-in users (saved on the user).
Route::post('locale', LocaleController::class)->name('locale.update');

// One-time setup link sent on WhatsApp (signed, single-use, 7 days): "Create your password".
Route::middleware('throttle:20,1')->group(function () {
    Route::get('setup-password/{user}', [SetupPasswordController::class, 'show'])->name('password.setup');
    Route::post('setup-password/{user}', [SetupPasswordController::class, 'store'])->name('password.setup.store');
});

// The photo of a phone notification: a signed link for one owner, as the session may have expired.
Route::get('push-photos/{photo}/{user}', [AnnouncementPhotoController::class, 'push'])
    ->middleware(['signed:relative', 'throttle:60,1'])->name('announcement-photos.push');

Route::middleware('auth')->group(function () {
    Route::get('announcement-photos/{photo}', [AnnouncementPhotoController::class, 'show'])->name('announcement-photos.show');

    // After logging in with a temporary password: required before anything else.
    Route::get('password/create', [CreatePasswordController::class, 'show'])->name('password.create');
    Route::post('password/create', [CreatePasswordController::class, 'store'])->name('password.create.store');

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
        Route::livewire('buildings/{building}/announcements/create', 'pages::admin.announcement-form')->name('admin.announcements.create');
        Route::livewire('announcements/{announcement}/edit', 'pages::admin.announcement-form')->name('admin.announcements.edit');
        Route::livewire('owners', 'pages::admin.owners')->name('admin.owners.index');
        Route::livewire('owners/{owner}/edit', 'pages::admin.owner-form')->name('admin.owners.edit');
        Route::livewire('owners/{owner}/announcements/create', 'pages::admin.announcement-form')->name('admin.owners.announcements.create');
    });

    Route::middleware('role:owner')->prefix('my')->group(function () {
        Route::livewire('/', 'pages::owner.home')->name('owner.home');
        Route::livewire('apartments/{apartment}', 'pages::owner.apartment')->name('owner.apartments.show');
        Route::livewire('apartments/{apartment}/expenses/{expense}', 'pages::owner.expense')->name('owner.expenses.show');
        Route::livewire('announcements/{announcement}', 'pages::owner.announcement')->name('owner.announcements.show');
        Route::livewire('notifications', 'pages::owner.notifications')->name('owner.notifications.index');
        Route::get('notifications/{notification}', OpenNotificationController::class)->name('owner.notifications.open');
        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('owner.push-subscriptions.store');
        Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('owner.push-subscriptions.destroy');
    });
});

require __DIR__.'/settings.php';
