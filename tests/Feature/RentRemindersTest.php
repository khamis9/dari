<?php

use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\LeaseRenewal;
use App\Notifications\RentDueSoon;
use App\Notifications\RentOverdue;
use App\Support\WhatsApp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;

/*
| notifications:rent-reminders: tenants are reminded once of rent due within 7 days, once of rent overdue,
| and of the renewal 60 and 30 days before it. Renewed leases and deactivated tenants are skipped.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-03-26 08:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create();
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'locale' => 'en']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'area' => 120]);
    // Monthly $200, 1 Jan – 31 Dec 2026; renewal on 31 Dec.
    $this->lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);
});

test('rent due within 7 days and rent overdue are each reminded once', function () {
    Notification::fake();
    $installments = $this->lease->installments;
    // January to March paid; April 1st is due in 6 days.
    foreach ($installments->take(3) as $paid) {
        payRent($paid, 20000);
    }

    $this->artisan('notifications:rent-reminders')->assertSuccessful();
    Notification::assertSentToTimes($this->tenant, RentDueSoon::class, 1);
    Notification::assertNotSentTo($this->tenant, RentOverdue::class);

    $this->artisan('notifications:rent-reminders');
    Notification::assertSentToTimes($this->tenant, RentDueSoon::class, 1);

    // April 2nd, still unpaid: overdue, once.
    $this->travelTo(Carbon::parse('2026-04-02 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:rent-reminders');
    $this->artisan('notifications:rent-reminders');
    Notification::assertSentToTimes($this->tenant, RentOverdue::class, 1);
    Notification::assertSentTo($this->tenant, RentOverdue::class, fn (RentOverdue $n) => $n->cents === 20000 && $n->dueOn === '2026-04-01');
});

test('a partly paid installment is reminded for what is left; a paid one is not', function () {
    Notification::fake();
    $installments = $this->lease->installments;
    payRent($installments[0], 20000);
    payRent($installments[1], 20000);
    payRent($installments[2], 5000);

    $this->artisan('notifications:rent-reminders');

    Notification::assertSentToTimes($this->tenant, RentOverdue::class, 1);
    Notification::assertSentTo($this->tenant, RentOverdue::class, fn (RentOverdue $n) => $n->cents === 15000);
});

test('the renewal is reminded 60 and 30 days before, once each; a renewed lease is not', function () {
    Notification::fake();
    foreach ($this->lease->installments as $installment) {
        payRent($installment, 20000);
    }

    $this->travelTo(Carbon::parse('2026-10-20 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:rent-reminders');
    Notification::assertNotSentTo($this->tenant, LeaseRenewal::class);

    $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:rent-reminders');
    $this->artisan('notifications:rent-reminders');
    Notification::assertSentToTimes($this->tenant, LeaseRenewal::class, 1);

    $this->travelTo(Carbon::parse('2026-12-01 09:00:00', 'Asia/Beirut'));
    $this->artisan('notifications:rent-reminders');
    $this->artisan('notifications:rent-reminders');
    Notification::assertSentToTimes($this->tenant, LeaseRenewal::class, 2);

    // Renewed: no more renewal reminders for it.
    makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'previous_lease_id' => $this->lease->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
    $this->lease->forceFill(['renewal_30_notified_for' => null, 'renewal_60_notified_for' => null])->save();
    $this->artisan('notifications:rent-reminders');
    Notification::assertSentToTimes($this->tenant, LeaseRenewal::class, 2);
});

test('a lease first seen inside 30 days gets one renewal reminder, not two', function () {
    Notification::fake();
    $this->lease->forceFill(['renews_on' => '2026-04-10'])->save();

    $this->artisan('notifications:rent-reminders');
    $this->artisan('notifications:rent-reminders');

    Notification::assertSentToTimes($this->tenant, LeaseRenewal::class, 1);
});

test('a new renewal date is reminded again', function () {
    Notification::fake();
    $this->lease->forceFill(['renews_on' => '2026-04-10'])->save();
    $this->artisan('notifications:rent-reminders');

    $this->actingAs($this->admin);
    Livewire::test('pages::admin.lease-form', ['lease' => $this->lease->fresh()])
        ->set('renews_on', '2026-04-20')
        ->call('save')
        ->assertHasNoErrors();

    $this->artisan('notifications:rent-reminders');
    Notification::assertSentToTimes($this->tenant, LeaseRenewal::class, 2);
});

test('deactivated tenants are not reminded', function () {
    Notification::fake();
    $this->tenant->forceFill(['deactivated_at' => now()])->save();

    $this->artisan('notifications:rent-reminders');

    Notification::assertNothingSentTo($this->tenant);
});

test('the reminders are saved for the bell and the notifications page, in the tenant\'s language, and open the lease', function () {
    $this->artisan('notifications:rent-reminders');

    $notification = $this->tenant->notifications()->where('type', RentOverdue::class)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->data['url'])->toBe('/rent/leases/'.$this->lease->id)
        ->and($notification->data['building'])->toBe('Sahat Residence')
        ->and(AppNotification::textFor($notification))->toContain('Overdue rent for apartment 3B: $600.00 in total. The oldest was due on 1 January 2026');

    $this->actingAs($this->tenant)
        ->get(route('client.notifications.index'))->assertOk()->assertSee('Rent');
    $this->get(route('client.notifications.open', $notification->id))->assertRedirect('/rent/leases/'.$this->lease->id);

    app()->setLocale('ar');
    expect(AppNotification::textFor($notification))->toContain('الشقة 3B');
});

test('tenants get the reminders as a phone push when they turned it on', function () {
    config(['webpush.vapid.public_key' => 'public', 'webpush.vapid.private_key' => 'private']);
    $this->tenant->updatePushSubscription('https://push.example.test/1', 'key', 'token');

    expect(RentOverdue::for($this->lease->installments()->withSum('payments', 'amount_cents')->first())->via($this->tenant))
        ->toContain(WebPushChannel::class);
});

test('deleting a lease deletes the notifications about it', function () {
    $this->artisan('notifications:rent-reminders');
    expect($this->tenant->notifications()->count())->toBeGreaterThan(0);

    $this->actingAs($this->admin);
    Livewire::test('pages::admin.lease', ['lease' => $this->lease])->call('delete');

    expect($this->tenant->notifications()->count())->toBe(0)
        ->and(Lease::count())->toBe(0);
});

test('several late installments are one reminder with their total, in the notification and on WhatsApp', function () {
    Notification::fake();
    payRent($this->lease->installments[0], 5000);

    $this->artisan('notifications:rent-reminders');
    $this->artisan('notifications:rent-reminders');

    // January $150 left, February and March in full.
    Notification::assertSentToTimes($this->tenant, RentOverdue::class, 1);
    Notification::assertSentTo($this->tenant, RentOverdue::class, fn (RentOverdue $n) => $n->cents === 55000 && $n->dueOn === '2026-01-01' && $n->count === 3);
    expect($this->lease->installments()->whereNotNull('overdue_notified_at')->count())->toBe(3);

    $text = rawurldecode(WhatsApp::rentReminderUrl($this->lease->load(['installments' => fn ($q) => $q->withSum('payments', 'amount_cents')])));
    expect($text)->toContain('Total overdue: $550.00')->toContain('1 January 2026');
});
