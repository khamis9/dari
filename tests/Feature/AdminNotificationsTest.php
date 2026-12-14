<?php

use App\Enums\AdminAlert;
use App\Models\Contract;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Notifications\Admin\AccountReady;
use App\Notifications\Admin\ContractRenewalDue;
use App\Notifications\Admin\LeaseRenewalDue;
use App\Notifications\AppNotification;
use App\Support\AccountSetup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;

/*
| Admin notifications: every active admin except the one who did the action, unless that admin turned the
| type off. In the app and by push, in each admin's own language.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-03-26 09:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create(['name' => 'Georges', 'locale' => 'en']);
    $this->other = User::factory()->admin()->create(['name' => 'Maya', 'locale' => 'ar']);
    $this->gone = User::factory()->admin()->create();
    AccountSetup::deactivate($this->gone);

    $this->client = User::factory()->client()->create(['name' => 'Nadine Khoury']);
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B']);
});

/** @return list<string> */
function adminTexts(User $admin, string $locale = 'en'): array
{
    app()->setLocale($locale);
    $texts = $admin->notifications()->latest()->get()->map(fn ($n) => AppNotification::textFor($n))->all();
    app()->setLocale('en');

    return $texts;
}

test('a new maintenance request reaches every active admin, in their own language', function () {
    Livewire::actingAs($this->client)->test('pages::maintenance.create')
        ->set('property_id', (string) $this->unit->id)
        ->set('category', 'sanitary')
        ->set('description', 'Leak')
        ->call('save')
        ->assertHasNoErrors();
    $request = MaintenanceRequest::sole();

    expect(adminTexts($this->admin))->toBe(['New maintenance request from Nadine Khoury for apartment 3B'])
        ->and(adminTexts($this->other, 'ar'))->toBe(["طلب صيانة جديد من Nadine Khoury عن الشقة \u{200E}3B"])
        ->and($this->gone->notifications()->count())->toBe(0)
        ->and($this->client->notifications()->count())->toBe(0)
        ->and($this->admin->notifications()->sole()->data)->toMatchArray([
            'kind' => 'maintenance',
            'url' => route('admin.maintenance.show', $request, false),
            'building' => 'Sahat Residence',
        ]);

    $request->delete();
    expect($this->admin->notifications()->count())->toBe(0);
});

test('a payment is told to the other admins, with who collected it; edits are not', function () {
    Livewire::actingAs($this->admin)->test('pages::admin.payment-form', ['property' => $this->unit])
        ->set('amount', '125')->call('save')->assertHasNoErrors();
    $payment = Payment::sole();

    expect($this->admin->notifications()->count())->toBe(0)
        ->and(adminTexts($this->other))->toBe(['Payment of $125.00 for apartment 3B, collected by Georges']);

    Livewire::actingAs($this->admin)->test('pages::admin.payment-form', ['payment' => $payment])
        ->set('amount', '130')->call('save')->assertHasNoErrors();
    expect($this->other->notifications()->count())->toBe(1);

    $payment->fresh()->delete();
    expect($this->other->notifications()->count())->toBe(0);
});

test('a rent payment is told to the other admins', function () {
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);

    Livewire::actingAs($this->other)->test('pages::admin.rent-payment-form', ['installment' => $lease->installments->first()->fresh()])
        ->set('amount', '200')->call('save')->assertHasNoErrors();

    expect($this->other->notifications()->count())->toBe(0)
        ->and(adminTexts($this->admin))->toBe(['Rent payment of $200.00 for apartment 3B, collected by Maya'])
        ->and($this->admin->notifications()->sole()->data['url'])->toBe(route('admin.leases.show', $lease, false));
});

test('overdue rent is told once per installment', function () {
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);
    foreach ($lease->installments->take(2) as $installment) {
        payRent($installment, 20000);
    }

    $this->artisan('notifications:rent-reminders')->assertSuccessful();
    $this->artisan('notifications:rent-reminders')->assertSuccessful();

    // March is overdue; April is not yet.
    expect(adminTexts($this->admin))->toBe(['Rent of $200.00 from Rami Haddad for apartment 3B was due on 1 March 2026 and is not paid'])
        ->and($this->other->notifications()->count())->toBe(1);
});

test('a lease renewal is told 30 days before, once, not at 60 days', function () {
    Notification::fake();
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);

    $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:rent-reminders');
    Notification::assertNotSentTo($this->admin, LeaseRenewalDue::class);

    $this->travelTo(Carbon::parse('2026-12-05 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:rent-reminders');
    $this->artisan('notifications:rent-reminders');

    Notification::assertSentToTimes($this->admin, LeaseRenewalDue::class, 1);
    Notification::assertSentToTimes($this->other, LeaseRenewalDue::class, 1);
    Notification::assertNotSentTo($this->gone, LeaseRenewalDue::class);
});

test('a client contract renewal is told once per renewal date', function () {
    $contract = $this->client->contract()->create(['type' => 'yearly', 'starts_on' => '2025-04-10', 'renews_on' => '2026-04-10']);

    $this->artisan('notifications:contract-renewals');
    $this->artisan('notifications:contract-renewals');

    expect(adminTexts($this->admin))->toBe(['The contract of Nadine Khoury renews on 10 April 2026'])
        ->and($this->admin->notifications()->sole()->data['url'])->toBe(route('admin.clients.show', $this->client, false));

    // The next cycle is told again.
    Contract::find($contract->id)->renew();
    $this->travelTo(Carbon::parse('2027-04-01 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:contract-renewals');

    expect($this->admin->notifications()->where('type', ContractRenewalDue::class)->count())->toBe(2);
});

test('a finished account setup is told to the admins; an admin setting up is not', function (string $role, string $text) {
    $user = User::factory()->{$role}()->create(['name' => 'Sami']);
    AccountSetup::temporaryPassword($user);

    AccountSetup::complete($user, 'new-password-123');

    expect(adminTexts($this->admin))->toBe([$text])
        ->and($this->gone->notifications()->count())->toBe(0);

    AccountSetup::complete($this->other, 'New-password-123!');
    expect($this->admin->notifications()->count())->toBe(1);
})->with([
    ['client', 'Client Sami finished setting up their account'],
    ['tenant', 'Tenant Sami finished setting up their account'],
    ['concierge', 'Concierge Sami finished setting up their account'],
]);

test('each admin switches each type off and on in Settings; all are on by default', function () {
    $component = Livewire::actingAs($this->admin)->test('pages::settings.notifications');
    foreach (AdminAlert::cases() as $alert) {
        $component->assertSet('alerts.'.$alert->value, true);
    }

    $component->set('alerts.account', false)->assertHasNoErrors();
    expect($this->admin->fresh()->muted_alerts)->toBe(['account']);

    auth()->logout();
    AccountReady::sendFor($this->client);
    expect($this->admin->notifications()->count())->toBe(0)
        ->and($this->other->notifications()->count())->toBe(1);

    Livewire::actingAs($this->admin->fresh())->test('pages::settings.notifications')
        ->assertSet('alerts.account', false)
        ->set('alerts.account', true);
    expect($this->admin->fresh()->muted_alerts)->toBeNull();
});

test('only admins have notification settings', function () {
    $this->actingAs($this->client)->get(route('admin.notification-settings.edit'))->assertForbidden();
});

test('push goes to admins with a subscribed device and opens the admin route', function () {
    config(['webpush.vapid.public_key' => 'public', 'webpush.vapid.private_key' => 'private']);
    $this->other->updatePushSubscription('https://push.example.com/a', 'key', 'token');
    Notification::fake();

    AccountReady::sendFor($this->client);

    Notification::assertSentTo($this->other, AccountReady::class, function (AccountReady $n, array $channels) {
        $message = $n->toWebPush($this->other)->toArray();

        return $channels === ['database', WebPushChannel::class]
            && $message['title'] === 'داري · الحساب'
            && $message['lang'] === 'ar'
            && str_contains($message['data']['url'], '/admin/notifications/');
    });
    Notification::assertSentTo($this->admin, AccountReady::class, fn (AccountReady $n, array $channels) => $channels === ['database']);
});

test('the bell shows the unread count; the list and its links are the admin\'s own', function () {
    AccountReady::sendFor($this->client);
    auth()->logout();
    $theirs = $this->other->notifications()->sole();
    $mine = $this->admin->notifications()->sole();

    $this->actingAs($this->admin)->get(route('admin.home'))
        ->assertOk()
        ->assertSee('data-test="notification-bell"', false)
        ->assertSee('1 unread notification');

    $this->get(route('admin.notifications.index'))
        ->assertOk()
        ->assertSee('Client Nadine Khoury finished setting up their account')
        ->assertSee(route('admin.notifications.open', $mine->id), false);

    $this->get(route('admin.notifications.open', $theirs->id))->assertNotFound();
    $this->get(route('admin.notifications.open', $mine->id))->assertRedirect(route('admin.clients.show', $this->client, false));
    expect($mine->fresh()->read_at)->not->toBeNull();

    Livewire::test('pages::client.notifications')->call('markAllAsRead')->assertDispatched('notifications-read');
    $this->post(route('admin.push-subscriptions.store'), ['endpoint' => 'https://push.example.com/b', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])->assertNoContent();
});

test('others cannot reach the admin notification routes', function () {
    $this->actingAs($this->client)->get(route('admin.notifications.index'))->assertForbidden();
});
