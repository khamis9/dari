<?php

use App\Http\Controllers\AnnouncementPhotoController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\CreatePasswordController;
use App\Http\Controllers\Auth\SetupPasswordController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MaintenancePhotoController;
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

// The photo of a phone notification: a signed link for one client, as the session may have expired.
Route::get('push-photos/{photo}/{user}', [AnnouncementPhotoController::class, 'push'])
    ->middleware(['signed:relative', 'throttle:60,1'])->name('announcement-photos.push');

// Receipt vouchers and account statements sent on WhatsApp: signed links that expire, no login needed.
Route::middleware(['signed', 'throttle:30,1'])->prefix('d')->name('documents.shared.')->group(function () {
    Route::get('receipts/{payment}', [DocumentController::class, 'sharedReceipt'])->name('receipt');
    Route::get('statements/properties/{property}', [DocumentController::class, 'sharedPropertyStatement'])->name('statements.property');
    Route::get('statements/clients/{client}', [DocumentController::class, 'sharedClientStatement'])->name('statements.client');
    Route::get('rent-receipts/{rentPayment}', [DocumentController::class, 'sharedRentReceipt'])->name('rent-receipt');
});

Route::middleware('auth')->group(function () {
    Route::get('announcement-photos/{photo}', [AnnouncementPhotoController::class, 'show'])->name('announcement-photos.show');
    Route::get('maintenance-photos/{photo}', MaintenancePhotoController::class)->name('maintenance-photos.show');

    // PDFs for the logged-in admin (any), client or tenant (their own only).
    Route::middleware('throttle:60,1')->prefix('documents')->name('documents.')->group(function () {
        Route::get('receipts/{payment}', [DocumentController::class, 'receipt'])->name('receipt');
        Route::get('statements/properties/{property}', [DocumentController::class, 'propertyStatement'])->name('statements.property');
        Route::get('statements/clients/{client}', [DocumentController::class, 'clientStatement'])->name('statements.client');
        Route::get('rent-receipts/{rentPayment}', [DocumentController::class, 'rentReceipt'])->name('rent-receipt');
    });

    // After logging in with a temporary password: required before anything else.
    Route::get('password/create', [CreatePasswordController::class, 'show'])->name('password.create');
    Route::post('password/create', [CreatePasswordController::class, 'store'])->name('password.create.store');

    // Kept because the starter kit links to it: send everyone to their own home.
    Route::get('dashboard', fn () => redirect()->to(Auth::user()->homePath()))->name('dashboard');

    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::livewire('/', 'pages::admin.home')->name('admin.home');
        // Every figure across the company, filtered by region and client (?region=&client=).
        Route::livewire('dashboard', 'pages::admin.dashboard')->name('admin.dashboard');
        // The admin's own notifications and phone push (the same list and controllers as clients').
        Route::livewire('notifications', 'pages::client.notifications')->name('admin.notifications.index');
        Route::get('notifications/{notification}', OpenNotificationController::class)->name('admin.notifications.open');
        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('admin.push-subscriptions.store');
        Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('admin.push-subscriptions.destroy');
        // A building (with its units) or a standalone property; units are added from their building.
        Route::livewire('properties/create', 'pages::admin.property-form')->name('admin.properties.create');
        Route::livewire('buildings/{building}', 'pages::admin.building')->name('admin.buildings.show');
        Route::livewire('buildings/{building}/units/create', 'pages::admin.property-form')->name('admin.units.create');
        Route::livewire('properties/{property}', 'pages::admin.property')->name('admin.properties.show');
        Route::livewire('properties/{property}/edit', 'pages::admin.property-form')->name('admin.properties.edit');
        Route::livewire('properties/{property}/payments/create', 'pages::admin.payment-form')->name('admin.payments.create');
        Route::livewire('payments/{payment}/edit', 'pages::admin.payment-form')->name('admin.payments.edit');
        // The collection log: every receipt, with who collected it.
        Route::livewire('receipts', 'pages::admin.receipts')->name('admin.receipts.index');
        Route::livewire('properties/{property}/expenses/create', 'pages::admin.expense-form')->name('admin.expenses.create');
        Route::livewire('expenses/{expense}', 'pages::admin.expense')->name('admin.expenses.show');
        Route::livewire('expenses/{expense}/edit', 'pages::admin.expense-form')->name('admin.expenses.edit');
        Route::livewire('buildings/{building}/announcements/create', 'pages::admin.announcement-form')->name('admin.announcements.create');
        Route::livewire('announcements/{announcement}/edit', 'pages::admin.announcement-form')->name('admin.announcements.edit');
        Route::livewire('clients', 'pages::admin.clients')->name('admin.clients.index');
        Route::livewire('clients/create', 'pages::admin.client-form')->name('admin.clients.create');
        Route::livewire('clients/{client}', 'pages::admin.client')->name('admin.clients.show');
        Route::livewire('clients/{client}/edit', 'pages::admin.client-form')->name('admin.clients.edit');
        Route::livewire('clients/{client}/announcements/create', 'pages::admin.announcement-form')->name('admin.clients.announcements.create');

        // An owners' union responsible who is not a client: their account and their portfolio, as they see it.
        Route::livewire('responsibles/{responsible}', 'pages::admin.responsible')->name('admin.responsibles.show');

        // Rentals: clients' properties the company rents out. A lease, its rent schedule and payments, its tenant.
        Route::livewire('rentals', 'pages::admin.rentals')->name('admin.rentals.index');
        Route::livewire('rentals/create', 'pages::admin.lease-form')->name('admin.leases.create');
        Route::livewire('leases/{lease}', 'pages::admin.lease')->name('admin.leases.show');
        Route::livewire('leases/{lease}/edit', 'pages::admin.lease-form')->name('admin.leases.edit');
        Route::livewire('leases/{renewing}/renew', 'pages::admin.lease-form')->name('admin.leases.renew');
        Route::livewire('rent-installments/{installment}/payments/create', 'pages::admin.rent-payment-form')->name('admin.rent-payments.create');
        Route::livewire('rent-payments/{rentPayment}/edit', 'pages::admin.rent-payment-form')->name('admin.rent-payments.edit');
        Route::livewire('tenants/create', 'pages::admin.tenant-form')->name('admin.tenants.create');
        Route::livewire('tenants/{tenant}', 'pages::admin.tenant')->name('admin.tenants.show');
        Route::livewire('tenants/{tenant}/edit', 'pages::admin.tenant-form')->name('admin.tenants.edit');

        // Maintenance: the requests, each with its follow-up, and its cost charged as an expense.
        Route::livewire('maintenance', 'pages::admin.maintenance')->name('admin.maintenance.index');
        Route::livewire('maintenance/{maintenanceRequest}', 'pages::admin.maintenance-request')->name('admin.maintenance.show');
        Route::livewire('maintenance/{maintenanceRequest}/charge', 'pages::admin.expense-form')->name('admin.maintenance.charge');

        // Services: what the company does for a property or a client, each time with its date, cost and charge.
        Route::livewire('services', 'pages::admin.services')->name('admin.services.index');
        Route::livewire('services/create', 'pages::admin.service-form')->name('admin.services.create');
        Route::livewire('services/{service}', 'pages::admin.service')->name('admin.services.show');
        Route::livewire('services/{service}/edit', 'pages::admin.service-form')->name('admin.services.edit');
        Route::livewire('services/{service}/record', 'pages::admin.service-item-form')->name('admin.services.record');
        Route::livewire('service-items/{serviceItem}', 'pages::admin.service-item-form')->name('admin.service-items.edit');
        Route::livewire('service-items/{serviceItem}/charge', 'pages::admin.expense-form')->name('admin.service-items.charge');

        // Tracking: municipality fees, cleaning invoices, renewals and pest control (?area=).
        Route::livewire('tracking', 'pages::admin.tracking')->name('admin.tracking.index');

        // Petty cash: cash given to admins, and what they spend from it, with approval.
        Route::livewire('petty-cash', 'pages::admin.petty-cash')->name('admin.petty-cash.index');
        Route::livewire('petty-cash/create/{kind}', 'pages::admin.petty-cash-form')->whereIn('kind', ['given', 'spent'])->name('admin.petty-cash.create');
        Route::livewire('petty-cash/holders/{holder}', 'pages::admin.petty-cash-holder')->name('admin.petty-cash.holder');
        Route::livewire('petty-cash/{entry}', 'pages::admin.petty-cash-entry')->whereNumber('entry')->name('admin.petty-cash.show');
        Route::livewire('petty-cash/{entry}/edit', 'pages::admin.petty-cash-form')->whereNumber('entry')->name('admin.petty-cash.edit');

        // Documents (PDFs and photos) of services, petty cash, contracts and leases: private files.
        Route::get('attachments/{attachment}', AttachmentController::class)->name('admin.attachments.show');
    });

    Route::middleware('role:client')->prefix('my')->group(function () {
        Route::livewire('/', 'pages::client.home')->name('client.home');
        Route::livewire('properties/{property}', 'pages::client.property')->name('client.properties.show');
        Route::livewire('properties/{property}/expenses/{expense}', 'pages::client.expense')->name('client.expenses.show');
        Route::livewire('announcements/{announcement}', 'pages::client.announcement')->name('client.announcements.show');

        // Links from before properties (notifications on phones): the unit kept its id.
        Route::get('apartments/{id}', fn (string $id) => redirect()->route('client.properties.show', $id, 301))->whereNumber('id');
        Route::get('apartments/{id}/expenses/{expense}', fn (string $id, string $expense) => redirect()->route('client.expenses.show', [$id, $expense], 301))
            ->whereNumber(['id', 'expense']);
    });

    // Notifications and phone push: clients, tenants and building contacts (the names stay client.* for links already sent).
    Route::middleware('role:client,tenant,concierge,union_responsible')->prefix('my')->group(function () {
        Route::livewire('notifications', 'pages::client.notifications')->name('client.notifications.index');
        Route::get('notifications/{notification}', OpenNotificationController::class)->name('client.notifications.open');
        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('client.push-subscriptions.store');
        Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('client.push-subscriptions.destroy');
    });

    // Maintenance requests, for those who send them: clients, tenants and building contacts.
    Route::middleware('role:client,tenant,concierge,union_responsible')->prefix('maintenance')->name('maintenance.')->group(function () {
        Route::livewire('/', 'pages::maintenance.index')->name('index');
        Route::livewire('create', 'pages::maintenance.create')->name('create');
        Route::livewire('{maintenanceRequest}', 'pages::maintenance.show')->name('show');
    });

    // Tenants: their leases, rent schedule, payments and receipts.
    Route::middleware('role:tenant')->prefix('rent')->group(function () {
        Route::livewire('/', 'pages::tenant.home')->name('tenant.home');
        Route::livewire('leases/{lease}', 'pages::tenant.lease')->name('tenant.leases.show');
    });

    // Building contacts: a concierge, or a building responsible (a client, or the owners' union's).
    Route::middleware('role:concierge,client,union_responsible')->prefix('building')->group(function () {
        Route::livewire('/', 'pages::contact.home')->name('contact.home');
        Route::livewire('{building}', 'pages::contact.building')->name('contact.buildings.show');
        Route::livewire('{building}/expenses/{expense}', 'pages::contact.expense')->name('contact.expenses.show');
        Route::livewire('{building}/announcements/{announcement}', 'pages::client.announcement')->name('contact.announcements.show');
    });
});

require __DIR__.'/settings.php';
