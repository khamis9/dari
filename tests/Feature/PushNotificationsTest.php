<?php

use App\Models\Announcement;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\SubscriptionInterface;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\WebPushChannel;

beforeEach(function () {
    config(['app.name' => 'Dari']);
    config(['webpush.vapid.public_key' => 'test-public-key', 'webpush.vapid.private_key' => 'test-private-key']);

    $this->owner = User::factory()->client()->create(['locale' => 'en']);
    $this->building = Property::factory()->create();
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => 'A1', 'area' => 100, 'owner_id' => $this->owner->id]);
});

function subscriptionPayload(string $endpoint = 'https://fcm.googleapis.com/fcm/send/device-1'): array
{
    return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'], 'content_encoding' => 'aes128gcm'];
}

/**
 * Stand-in for the push service: records what was sent and answers each endpoint with the given status.
 *
 * @param  array<string, int>  $statuses  endpoint => HTTP status (default 201)
 */
function fakePushService(array $statuses = []): ArrayObject
{
    $sent = new ArrayObject;

    $webPush = Mockery::mock(WebPush::class);
    $webPush->shouldReceive('queueNotification')->andReturnUsing(function (SubscriptionInterface $subscription, string $payload) use ($sent): void {
        $sent[] = ['endpoint' => $subscription->getEndpoint(), 'payload' => json_decode($payload, true)];
    });
    $webPush->shouldReceive('flush')->andReturnUsing(function () use ($sent, $statuses): Generator {
        foreach ($sent as $push) {
            $status = $statuses[$push['endpoint']] ?? 201;
            yield new MessageSentReport(new Request('POST', $push['endpoint']), new Response($status), $status < 300, $status < 300 ? 'OK' : 'Gone');
        }
    });

    app()->when(WebPushChannel::class)->needs(WebPush::class)->give(fn () => $webPush);

    return $sent;
}

test('an owner saves this device\'s push subscription', function () {
    $this->actingAs($this->owner)
        ->postJson(route('client.push-subscriptions.store'), subscriptionPayload())
        ->assertNoContent();

    $subscription = $this->owner->pushSubscriptions()->sole();
    expect($subscription->endpoint)->toBe('https://fcm.googleapis.com/fcm/send/device-1')
        ->and($subscription->auth_token)->toBe('tBHItJI5svbpez7KI4CCXg')
        ->and($subscription->content_encoding?->value ?? $subscription->content_encoding)->toBe('aes128gcm');
});

test('one subscription per device: saving again updates it, another device adds one', function () {
    $this->actingAs($this->owner);

    $this->postJson(route('client.push-subscriptions.store'), subscriptionPayload())->assertNoContent();
    $this->postJson(route('client.push-subscriptions.store'), subscriptionPayload())->assertNoContent();
    $this->postJson(route('client.push-subscriptions.store'), subscriptionPayload('https://web.push.apple.com/device-2'))->assertNoContent();

    expect($this->owner->pushSubscriptions()->count())->toBe(2);
});

test('a device used by another owner moves to the owner now logged in', function () {
    $other = User::factory()->client()->create();
    $other->updatePushSubscription('https://fcm.googleapis.com/fcm/send/device-1');

    $this->actingAs($this->owner)->postJson(route('client.push-subscriptions.store'), subscriptionPayload())->assertNoContent();

    expect($other->pushSubscriptions()->count())->toBe(0)
        ->and($this->owner->pushSubscriptions()->count())->toBe(1);
});

test('a subscription needs an https endpoint and its keys', function (array $payload, string $error) {
    $this->actingAs($this->owner)
        ->postJson(route('client.push-subscriptions.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($error);

    expect(PushSubscription::count())->toBe(0);
})->with([
    'no endpoint' => [['keys' => ['p256dh' => 'x', 'auth' => 'y']], 'endpoint'],
    'http endpoint' => [['endpoint' => 'http://push.example.com/1', 'keys' => ['p256dh' => 'x', 'auth' => 'y']], 'endpoint'],
    'no keys' => [['endpoint' => 'https://push.example.com/1'], 'keys.p256dh'],
]);

test('guests cannot save a subscription', function () {
    $this->postJson(route('client.push-subscriptions.store'), subscriptionPayload())->assertUnauthorized();
});

test('a notification is pushed to each of the owner\'s devices, in their language, opening the notification', function () {
    $this->owner->updatePushSubscription('https://push.example.com/phone', 'key', 'auth');
    $this->owner->updatePushSubscription('https://push.example.com/tablet', 'key', 'auth');
    $sent = fakePushService();

    $announcement = Announcement::create(['property_id' => $this->building->id, 'title' => 'Elevator repair', 'body' => 'x', 'announcement_date' => '2026-12-08']);
    NewAnnouncement::sendFor($announcement);

    $notification = $this->owner->notifications()->sole();

    expect(array_column($sent->getArrayCopy(), 'endpoint'))->toBe(['https://push.example.com/phone', 'https://push.example.com/tablet'])
        ->and($sent[0]['payload'])->toMatchArray([
            'title' => 'Dari · New announcement',
            'body' => 'Elevator repair',
            'icon' => '/icons/icon-192.png',
            'badge' => '/brand/dari/dari-mark-white.png',
            'lang' => 'en',
            'dir' => 'ltr',
            'data' => ['url' => route('client.notifications.open', $notification->id, false)],
        ]);
});

test('push texts follow the owner\'s language', function () {
    $this->owner->update(['locale' => 'ar']);
    $this->owner->updatePushSubscription('https://push.example.com/phone', 'key', 'auth');
    $sent = fakePushService();

    NewAnnouncement::sendFor(Announcement::create(['property_id' => $this->building->id, 'title' => 'تصليح المصعد', 'body' => 'x', 'announcement_date' => '2026-12-08']));

    expect($sent[0]['payload'])->toMatchArray(['title' => 'داري · إعلان جديد', 'body' => 'تصليح المصعد', 'lang' => 'ar', 'dir' => 'rtl']);
});

test('expired subscriptions (404 or 410) are removed, working ones kept', function () {
    $this->owner->updatePushSubscription('https://push.example.com/gone', 'key', 'auth');
    $this->owner->updatePushSubscription('https://push.example.com/not-found', 'key', 'auth');
    $this->owner->updatePushSubscription('https://push.example.com/ok', 'key', 'auth');
    $this->owner->updatePushSubscription('https://push.example.com/busy', 'key', 'auth');
    fakePushService(['https://push.example.com/gone' => 410, 'https://push.example.com/not-found' => 404, 'https://push.example.com/busy' => 429]);

    NewAnnouncement::sendFor(Announcement::create(['property_id' => $this->building->id, 'title' => 'Water cut', 'body' => 'x', 'announcement_date' => '2026-12-08']));

    expect($this->owner->pushSubscriptions()->pluck('endpoint')->sort()->values()->all())
        ->toBe(['https://push.example.com/busy', 'https://push.example.com/ok']);
});

test('owners without a subscription, or without VAPID keys, get in-app notifications only', function () {
    $announcement = Announcement::create(['property_id' => $this->building->id, 'title' => 'Water cut', 'body' => 'x', 'announcement_date' => '2026-12-08']);

    expect((new NewAnnouncement($announcement))->via($this->owner))->toBe(['database']);

    $this->owner->updatePushSubscription('https://push.example.com/phone', 'key', 'auth');
    expect((new NewAnnouncement($announcement))->via($this->owner))->toBe(['database', WebPushChannel::class]);

    config(['webpush.vapid.public_key' => null]);
    expect((new NewAnnouncement($announcement))->via($this->owner))->toBe(['database']);
});

test('the owner home offers to turn on notifications only when push is set up', function () {
    $this->actingAs($this->owner)->get(route('client.home'))
        ->assertSee('Get notified about new expenses, announcements and your monthly balance')
        ->assertSee('Turn on notifications')
        ->assertSee('test-public-key');

    config(['webpush.vapid.public_key' => null]);

    $this->get(route('client.home'))->assertDontSee('Turn on notifications');
});

test('the service worker only handles push and notification clicks', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("addEventListener('push'")
        ->toContain("addEventListener('notificationclick'")
        ->not->toContain("addEventListener('fetch'")
        ->not->toContain('caches.');
});
