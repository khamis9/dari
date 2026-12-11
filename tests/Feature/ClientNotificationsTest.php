<?php

use App\Models\Announcement;
use App\Models\Property;
use App\Models\Expense;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use App\Notifications\ClientNotification;
use App\Support\Locales;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    // No phone push in these tests: in-app notifications only.
    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

    $this->admin = User::factory()->admin()->create();
    $this->en = User::factory()->client()->create(['locale' => 'en']);
    $this->ar = User::factory()->client()->create(['locale' => 'ar']);
    $this->elsewhere = User::factory()->client()->create(['locale' => 'en']);

    // Cedar: two owners and an apartment without one. Olive: another owner only.
    $this->cedar = Property::factory()->create(['name' => 'Cedar Tower']);
    $this->olive = Property::factory()->create(['name' => 'Olive Court']);

    $this->aptEn = Property::create(['type' => 'apartment', 'building_id' => $this->cedar->id, 'name' => 'A1', 'area' => 100, 'owner_id' => $this->en->id]);
    $this->aptAr = Property::create(['type' => 'apartment', 'building_id' => $this->cedar->id, 'name' => 'A2', 'area' => 300, 'owner_id' => $this->ar->id]);
    Property::create(['type' => 'apartment', 'building_id' => $this->cedar->id, 'name' => 'A3', 'area' => 100]);
    Property::create(['type' => 'apartment', 'building_id' => $this->olive->id, 'name' => 'B1', 'area' => 120, 'owner_id' => $this->elsewhere->id]);

    $this->actingAs($this->admin);
});

function createAnnouncement(Property $building, string $title = 'Water cut'): Announcement
{
    Livewire::test('pages::admin.announcement-form', ['building' => $building])
        ->set('title', $title)
        ->set('body', 'No water on Monday.')
        ->call('save')
        ->assertHasNoErrors();

    return Announcement::latest('id')->firstOrFail();
}

function createExpense(Property $building, string $amount = '500', string $title = 'Diesel'): Expense
{
    Livewire::test('pages::admin.expense-form', ['property' => $building])
        ->set('title', $title)
        ->set('amount', $amount)
        ->call('save')
        ->assertHasNoErrors();

    return Expense::latest('id')->firstOrFail();
}

function notificationTexts(User $user): array
{
    // What the owner's list shows, in their saved language.
    return Locales::with($user->preferredLocale(), fn () => $user->notifications()->get()->map(fn ($n) => ClientNotification::textFor($n))->all());
}

test('a new announcement notifies the owners of that building only', function () {
    Notification::fake();

    $announcement = createAnnouncement($this->cedar);

    Notification::assertSentToTimes($this->en, NewAnnouncement::class, 1);
    Notification::assertSentToTimes($this->ar, NewAnnouncement::class, 1);
    Notification::assertSentTo($this->en, fn (NewAnnouncement $n) => $n->announcement->is($announcement));
    Notification::assertNotSentTo([$this->elsewhere, $this->admin], NewAnnouncement::class);
    Notification::assertCount(2);
});

test('an owner with several apartments in the building gets one announcement notification', function () {
    Property::create(['type' => 'apartment', 'building_id' => $this->cedar->id, 'name' => 'A4', 'area' => 90, 'owner_id' => $this->en->id]);
    Notification::fake();

    createAnnouncement($this->cedar);

    Notification::assertSentToTimes($this->en, NewAnnouncement::class, 1);
});

test('editing an announcement notifies nobody', function () {
    $announcement = Announcement::create(['property_id' => $this->cedar->id, 'title' => 'Water cut', 'body' => 'x', 'announcement_date' => '2026-12-08']);
    Notification::fake();

    Livewire::test('pages::admin.announcement-form', ['announcement' => $announcement])
        ->set('title', 'Water cut moved to Tuesday')
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertNothingSent();
});

test('the announcement notification text is its title and opens it', function () {
    $announcement = createAnnouncement($this->cedar, 'Elevator repair');

    $notification = $this->ar->notifications()->sole();

    expect($notification->data)->toMatchArray([
        'kind' => 'announcement',
        'params' => ['title' => 'Elevator repair'],
        'url' => route('client.announcements.show', $announcement, false),
        'building' => 'Cedar Tower',
    ]);
});

test('a new expense notifies each owner charged, with their share and apartment', function () {
    Notification::fake();

    // $500 over 100 / 300 / 100 m²: $100, $300, $100 (A3 has no owner).
    $expense = createExpense($this->cedar);

    Notification::assertSentToTimes($this->en, NewExpense::class, 1);
    Notification::assertSentTo($this->en, fn (NewExpense $n) => $n->expense->is($expense) && $n->property->is($this->aptEn) && $n->shareCents === 10000);
    Notification::assertSentTo($this->ar, fn (NewExpense $n) => $n->property->is($this->aptAr) && $n->shareCents === 30000);
    Notification::assertNotSentTo([$this->elsewhere, $this->admin], NewExpense::class);
    Notification::assertCount(2);
});

test('an owner with two charged apartments gets one notification per apartment', function () {
    $second = Property::create(['type' => 'apartment', 'building_id' => $this->cedar->id, 'name' => 'A4', 'area' => 100, 'owner_id' => $this->en->id]);
    Notification::fake();

    createExpense($this->cedar, '600');

    Notification::assertSentToTimes($this->en, NewExpense::class, 2);
    Notification::assertSentTo($this->en, fn (NewExpense $n) => $n->property->is($second) && $n->shareCents === 10000);
});

test('editing or deleting an expense notifies nobody', function () {
    $expense = createExpense($this->cedar);
    Notification::fake();

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])
        ->set('amount', '900')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::admin.expense-form', ['expense' => $expense->fresh()])
        ->call('delete');

    Notification::assertNothingSent();
    expect(Expense::count())->toBe(0);
});

test('notification texts are in each owner\'s saved language, Arabic by default', function () {
    $noLocale = User::factory()->client()->create(['locale' => null]);
    Property::create(['type' => 'apartment', 'building_id' => $this->cedar->id, 'name' => 'A5', 'area' => 500, 'owner_id' => $noLocale->id]);

    // $1,000 over 100 / 300 / 100 / 500 m².
    createExpense($this->cedar, '1000');

    expect(notificationTexts($this->en))->toBe(['New expense: Diesel, your share $100.00 for apartment A1'])
        ->and(notificationTexts($this->ar))->toBe(["مصروف جديد: Diesel، حصتك \u{200E}\$300.00 عن الشقة A2"])
        ->and(notificationTexts($noLocale))->toBe(["مصروف جديد: Diesel، حصتك \u{200E}\$500.00 عن الشقة A5"])
        ->and($this->admin->notifications()->count())->toBe(0)
        ->and(app()->getLocale())->toBe('en');
});

test('the expense notification opens the owner\'s share of it', function () {
    $expense = createExpense($this->cedar);

    expect($this->en->notifications()->sole()->data)->toMatchArray([
        'kind' => 'expense',
        'url' => route('client.expenses.show', [$this->aptEn, $expense], false),
        'building' => 'Cedar Tower',
    ]);
});

test('owner notifications are queued', function () {
    Queue::fake();

    createAnnouncement($this->cedar);

    expect(new NewAnnouncement(new Announcement))->toBeInstanceOf(ShouldQueue::class);
    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

test('owners see the unread count on Notifications (sidebar and tab bar); the admin has none', function () {
    createAnnouncement($this->cedar, 'First');
    createAnnouncement($this->cedar, 'Second');

    $this->actingAs($this->en)->get(route('client.home'))
        ->assertOk()
        ->assertSee(route('client.notifications.index'))
        ->assertSee('2 unread notifications')
        ->assertSeeInOrder(['data-test="unread-count"', '>2</span>'], false);

    $this->actingAs($this->admin)->get(route('admin.home'))
        ->assertOk()
        ->assertDontSee('data-test="unread-count"', false)
        ->assertDontSee(route('client.notifications.index'));
});

test('owners get a bottom tab bar on top-level pages only, with the unread badge on Notifications', function () {
    createAnnouncement($this->cedar, 'First');

    foreach (['client.home', 'client.notifications.index', 'profile.edit'] as $route) {
        $this->actingAs($this->en)->get(route($route))
            ->assertOk()
            ->assertSee('data-test="tab-bar"', false)
            ->assertSee(route('client.notifications.index'))
            ->assertSee('1 unread notification');
    }

    $apartment = $this->en->properties()->first();
    $this->actingAs($this->en)->get(route('client.properties.show', $apartment))
        ->assertOk()
        ->assertDontSee('data-test="tab-bar"', false);
});

test('Notifications has no badge when everything is read', function () {
    createAnnouncement($this->cedar);
    $this->en->unreadNotifications->markAsRead();

    $this->actingAs($this->en)->get(route('client.home'))
        ->assertSee(route('client.notifications.index'))
        ->assertDontSee('data-test="unread-count"', false);
});

test('the notifications page lists the owner\'s own notifications, newest first, unread highlighted', function () {
    $this->travelTo(now()->subHour());
    createAnnouncement($this->cedar, 'Older notice');
    $this->travelBack();
    createAnnouncement($this->olive, 'Olive only notice');
    createAnnouncement($this->cedar, 'Newer notice');
    $this->en->notifications()->where('data->params->title', 'Older notice')->update(['read_at' => now()]);

    $this->actingAs($this->en)->get(route('client.notifications.index'))
        ->assertOk()
        ->assertSeeInOrder(['Newer notice', 'Older notice'])
        ->assertSeeInOrder(['data-unread="true"', 'Newer notice', 'data-unread="false"', 'Older notice'], false)
        ->assertDontSee('Olive only notice')
        ->assertSee('Mark all as read');
});

test('opening a notification marks it read and goes to its page', function () {
    $announcement = createAnnouncement($this->cedar);
    $notification = $this->en->notifications()->sole();

    $this->actingAs($this->en)->get(route('client.notifications.open', $notification->id))
        ->assertRedirect(route('client.announcements.show', $announcement, false));

    expect($notification->fresh()->read_at)->not->toBeNull()
        ->and($this->ar->unreadNotifications()->count())->toBe(1);
});

test('mark all as read clears the owner\'s unread notifications only', function () {
    createAnnouncement($this->cedar, 'First');
    createAnnouncement($this->cedar, 'Second');

    $this->actingAs($this->en);

    Livewire::test('pages::client.notifications')
        ->assertSee('Mark all as read')
        ->call('markAllAsRead')
        ->assertDontSee('Mark all as read');

    expect($this->en->unreadNotifications()->count())->toBe(0)
        ->and($this->ar->unreadNotifications()->count())->toBe(2);
});

test('an owner cannot open, read or mark another owner\'s notifications', function () {
    createAnnouncement($this->cedar, 'For the Arabic owner');
    $theirs = $this->ar->notifications()->sole();

    $this->actingAs($this->en)->get(route('client.notifications.open', $theirs->id))->assertNotFound();
    expect($theirs->fresh()->read_at)->toBeNull();

    // The other owner's list is not visible, and "mark all" never reaches it.
    $this->en->notifications()->delete();
    $this->actingAs($this->en)->get(route('client.notifications.index'))
        ->assertSee('No notifications yet.')
        ->assertDontSee('For the Arabic owner');

    Livewire::test('pages::client.notifications')->call('markAllAsRead');
    expect($theirs->fresh()->read_at)->toBeNull();
});

test('the admin has no notifications pages', function () {
    $this->get(route('client.notifications.index'))->assertForbidden();
    $this->post(route('client.push-subscriptions.store'))->assertForbidden();
});

test('the notifications page is in Arabic for Arabic owners', function () {
    createAnnouncement($this->cedar);

    $this->actingAs($this->ar)->get(route('client.notifications.index'))
        ->assertSee(['الإشعارات', 'تحديد الكل كمقروء', 'إعلان']);
});
