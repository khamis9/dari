<?php

use App\Models\Announcement;
use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use App\Support\WhatsApp;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;

/*
| Pre-launch security review: every way an owner could reach data that is not theirs, or an admin
| action, by changing an id in a URL or by calling a Livewire method directly.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->alice = User::factory()->client()->create(['locale' => 'en']);
    $this->bob = User::factory()->client()->create(['locale' => 'en']);

    $this->building = Property::factory()->create();
    $this->otherBuilding = Property::factory()->create();

    $this->aliceApt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => 'A1', 'area' => 100, 'owner_id' => $this->alice->id]);
    $this->bobApt = Property::create(['type' => 'apartment', 'building_id' => $this->otherBuilding->id, 'name' => 'B1', 'area' => 120, 'owner_id' => $this->bob->id]);

    $this->bobExpense = Expense::create(['property_id' => $this->otherBuilding->id, 'title' => 'Bob diesel', 'amount_cents' => 50_00, 'expense_date' => '2026-12-01']);
    $this->bobExpense->recalculateCharges();
    $this->aliceExpense = Expense::create(['property_id' => $this->building->id, 'title' => 'Alice diesel', 'amount_cents' => 30_00, 'expense_date' => '2026-12-01']);
    $this->aliceExpense->recalculateCharges();

    $this->bobPayment = Payment::create(['property_id' => $this->bobApt->id, 'amount_cents' => 10_00, 'payment_date' => '2026-12-02', 'method' => 'cash']);
    $this->bobAnnouncement = Announcement::create(['property_id' => $this->otherBuilding->id, 'title' => 'Bob notice', 'body' => 'Water cut', 'announcement_date' => '2026-12-01']);
});

/** The Livewire snapshot of the page's own component on a rendered page (not the global search above it). */
function pageSnapshot(TestResponse $response): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $response->getContent(), $m);

    $snapshot = collect($m[1])
        ->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES | ENT_HTML5))
        ->first(fn (string $json): bool => json_decode($json, true)['memo']['name'] !== 'global-search');
    expect($snapshot)->not->toBeNull();

    return $snapshot;
}

/** Replay a Livewire action over HTTP, as a browser (or an attacker with the browser's tools) would send it. */
function callLivewire(string $snapshot, string $method, array $params = [], array $updates = []): TestResponse
{
    return test()->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
        ]],
    ]);
}

// ---- Owners only see their own data, whatever id they put in the URL ----

test('an owner gets 404 for another owner\'s apartment, expense share and announcement', function () {
    $this->actingAs($this->alice);

    $this->get(route('client.properties.show', $this->bobApt))->assertNotFound();
    $this->get(route('client.expenses.show', [$this->bobApt, $this->bobExpense]))->assertNotFound();
    $this->get(route('client.announcements.show', $this->bobAnnouncement))->assertNotFound();

    // Own apartment, but an expense of another building (no charge on this apartment).
    $this->get(route('client.expenses.show', [$this->aliceApt, $this->bobExpense]))->assertNotFound();

    // Own pages still work.
    $this->get(route('client.properties.show', $this->aliceApt))->assertOk()->assertDontSee('Bob diesel');
    $this->get(route('client.expenses.show', [$this->aliceApt, $this->aliceExpense]))->assertOk();
});

test('an owner cannot open, or mark as read, another owner\'s notification', function () {
    NewAnnouncement::sendFor($this->bobAnnouncement);
    $bobs = $this->bob->notifications()->firstOrFail();

    $this->actingAs($this->alice)->get(route('client.notifications.open', $bobs->id))->assertNotFound();
    expect($bobs->fresh()->read_at)->toBeNull();

    $this->get(route('client.notifications.index'))->assertOk()->assertDontSee('Bob notice');
});

test('an owner\'s home shows only their apartments and their buildings\' announcements', function () {
    $this->actingAs($this->alice)->get(route('client.home'))
        ->assertOk()
        ->assertDontSee('Bob notice')
        ->assertDontSee($this->otherBuilding->name);
});

test('an owner gets 403 on every admin page', function () {
    $this->actingAs($this->alice);

    foreach ([
        route('admin.home'),
        route('admin.buildings.show', $this->building),
        route('admin.properties.edit', $this->building),
        route('admin.properties.show', $this->aliceApt),
        route('admin.properties.edit', $this->aliceApt),
        route('admin.payments.create', $this->aliceApt),
        route('admin.payments.edit', $this->bobPayment),
        route('admin.expenses.show', $this->aliceExpense),
        route('admin.expenses.edit', $this->aliceExpense),
        route('admin.announcements.edit', $this->bobAnnouncement),
        route('admin.clients.index'),
        route('admin.clients.create'),
        route('admin.clients.show', $this->bob),
        route('admin.clients.edit', $this->bob),
        route('admin.properties.create'),
        route('admin.units.create', $this->building),
    ] as $url) {
        $this->get($url)->assertForbidden();
    }
});

test('admin components refuse an owner even when mounted directly (policies)', function (string $component, Closure $params) {
    Livewire::actingAs($this->alice)->test($component, $params($this))->assertForbidden();
})->with([
    'home' => ['pages::admin.home', fn ($t) => []],
    'building' => ['pages::admin.building', fn ($t) => ['building' => $t->building]],
    'building form' => ['pages::admin.property-form', fn ($t) => ['building' => $t->building]],
    'property' => ['pages::admin.property', fn ($t) => ['property' => $t->aliceApt]],
    'property form' => ['pages::admin.property-form', fn ($t) => ['property' => $t->aliceApt]],
    'new property form' => ['pages::admin.property-form', fn ($t) => []],
    'payment form' => ['pages::admin.payment-form', fn ($t) => ['payment' => $t->bobPayment]],
    'expense' => ['pages::admin.expense', fn ($t) => ['expense' => $t->aliceExpense]],
    'expense form' => ['pages::admin.expense-form', fn ($t) => ['expense' => $t->aliceExpense]],
    'announcement form' => ['pages::admin.announcement-form', fn ($t) => ['announcement' => $t->bobAnnouncement]],
    'clients' => ['pages::admin.clients', fn ($t) => []],
    'client page' => ['pages::admin.client', fn ($t) => ['client' => $t->bob]],
    'client form' => ['pages::admin.client-form', fn ($t) => ['client' => $t->bob]],
    'new client form' => ['pages::admin.client-form', fn ($t) => []],
    'building contacts' => ['building-contacts', fn ($t) => ['building' => $t->building]],
]);

test('the admin cannot edit the admin account through the owner form', function () {
    $this->actingAs($this->admin)->get(route('admin.clients.edit', $this->admin))->assertNotFound();
});

// ---- Livewire actions replayed by an owner with an admin page's snapshot ----

test('an owner replaying admin actions over HTTP is refused and nothing changes', function (Closure $url, string $method, array $updates, Closure $unchanged) {
    $updates = array_map(fn ($value) => $value === '__ALICE__' ? (string) $this->alice->id : $value, $updates);
    $snapshot = pageSnapshot($this->actingAs($this->admin)->get($url($this))->assertOk());

    auth()->logout();

    callLivewire($snapshot, $method, updates: $updates)->assertStatus(401);
    $this->actingAs($this->alice);
    callLivewire($snapshot, $method, updates: $updates)->assertForbidden();

    $unchanged($this);
})->with([
    'delete an expense' => [fn ($t) => route('admin.expenses.edit', $t->bobExpense), 'delete', [],
        fn ($t) => expect(Expense::find($t->bobExpense->id))->not->toBeNull()->and($t->bobExpense->charges()->count())->toBe(1)],
    'change an expense amount' => [fn ($t) => route('admin.expenses.edit', $t->bobExpense), 'save', ['amount' => '1'],
        fn ($t) => expect($t->bobExpense->fresh()->amount_cents)->toBe(50_00)],
    'delete a payment' => [fn ($t) => route('admin.payments.edit', $t->bobPayment), 'delete', [],
        fn ($t) => expect(Payment::find($t->bobPayment->id))->not->toBeNull()],
    'record a payment' => [fn ($t) => route('admin.payments.create', $t->aliceApt), 'save', ['amount' => '999'],
        fn ($t) => expect($t->aliceApt->payments()->count())->toBe(0)],
    'delete an announcement' => [fn ($t) => route('admin.announcements.edit', $t->bobAnnouncement), 'delete', [],
        fn ($t) => expect(Announcement::find($t->bobAnnouncement->id))->not->toBeNull()],
    'set another client\'s password' => [fn ($t) => route('admin.clients.show', $t->bob), 'setPassword', ['password' => 'hijacked-123'],
        fn ($t) => expect(Hash::check('password', $t->bob->fresh()->password))->toBeTrue()],
    'take over an apartment' => [fn ($t) => route('admin.properties.edit', $t->bobApt), 'save', ['client_id' => '__ALICE__'],
        fn ($t) => expect($t->bobApt->fresh()->owner_id)->toBe($t->bob->id)],
    'rename a building' => [fn ($t) => route('admin.properties.edit', $t->otherBuilding), 'save', ['name' => 'Hacked'],
        fn ($t) => expect($t->otherBuilding->fresh()->name)->not->toBe('Hacked')],
]);

test('the same replay works for the admin, so the refusal above is the role check', function () {
    $snapshot = pageSnapshot($this->actingAs($this->admin)->get(route('admin.payments.edit', $this->bobPayment))->assertOk());

    callLivewire($snapshot, 'delete')->assertOk();

    expect(Payment::find($this->bobPayment->id))->toBeNull();
});

test('a Livewire snapshot cannot be edited to point at another record', function () {
    $snapshot = pageSnapshot($this->actingAs($this->admin)->get(route('admin.payments.edit', $this->bobPayment))->assertOk());

    $tampered = str_replace('"key":'.$this->bobPayment->id, '"key":999', $snapshot);
    expect($tampered)->not->toBe($snapshot);

    $this->withoutExceptionHandling();
    expect(fn () => callLivewire($tampered, 'delete'))->toThrow(CorruptComponentPayloadException::class);
    expect(Payment::find($this->bobPayment->id))->not->toBeNull();
});

// ---- Login, passwords and sessions ----

test('passwords are stored hashed', function () {
    $owner = User::factory()->client()->create(['password' => 'secret-pass-1']);

    expect($owner->getRawOriginal('password'))->not->toBe('secret-pass-1')
        ->and(Hash::isHashed($owner->getRawOriginal('password')))->toBeTrue()
        ->and(Hash::check('secret-pass-1', $owner->password))->toBeTrue();
});

test('login is throttled per account even when the phone is written differently', function () {
    $this->alice->update(['phone' => '03123456']);

    foreach (['03123456', '03 123 456', '+961 3 123 456', '00961-3-123456', '3123456'] as $login) {
        $this->post(route('login.store'), ['login' => $login, 'password' => 'wrong'])->assertRedirect();
    }

    $this->post(route('login.store'), ['login' => '03123456', 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});

test('login is throttled per IP across accounts', function () {
    for ($i = 0; $i < 20; $i++) {
        $this->post(route('login.store'), ['login' => "nobody{$i}", 'password' => 'wrong'])->assertRedirect();
    }

    $this->post(route('login.store'), ['login' => 'nobody99', 'password' => 'wrong'])->assertTooManyRequests();
});

test('the session id changes on login and the session is invalidated on logout', function () {
    $this->get(route('login'));
    $before = session()->getId();

    $this->post(route('login.store'), ['login' => $this->alice->username, 'password' => 'password'])->assertRedirect('/my');
    $this->assertAuthenticatedAs($this->alice);
    expect(session()->getId())->not->toBe($before);

    $loggedIn = session()->getId();
    $this->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();
    expect(session()->getId())->not->toBe($loggedIn);
});

test('session cookies are HTTP-only and same-site; production also needs SESSION_SECURE_COOKIE', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');

    $env = file_get_contents(base_path('.env.example'));
    expect($env)->toContain('SESSION_SECURE_COOKIE=true')->toContain('APP_DEBUG=false')->toContain('APP_ENV=production');
});

test('a new setup link sent by the admin logs the owner out of their other sessions', function () {
    $this->actingAs($this->alice)->get(route('client.home'))->assertOk();

    Livewire::actingAs($this->admin)->test('pages::admin.client', ['client' => $this->alice])
        ->call('sendSetupLink')
        ->assertHasNoErrors();

    auth()->forgetGuards();
    $this->get(route('client.home'))->assertRedirect(route('login'));
});

test('every state-changing route is behind CSRF protection (the web middleware group)', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []);

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect(in_array('web', $route->gatherMiddleware(), true))->toBeTrue('Route without CSRF protection: '.$route->uri());
    }
});

// ---- Output escaping (XSS) ----

test('user text is escaped everywhere: names, titles, bodies, notes, notification texts', function () {
    $evil = '<script>alert(1)</script><img src=x onerror=alert(2)>';

    $this->alice->update(['name' => $evil]);
    $this->building->update(['name' => $evil, 'location' => $evil, 'notes' => $evil]);
    $this->aliceExpense->update(['title' => $evil, 'notes' => $evil]);
    $announcement = Announcement::create(['property_id' => $this->building->id, 'title' => $evil, 'body' => $evil, 'announcement_date' => '2026-12-05']);
    NewAnnouncement::sendFor($announcement);

    $pages = [
        [$this->admin, route('admin.home')],
        [$this->admin, route('admin.buildings.show', $this->building)],
        [$this->admin, route('admin.properties.show', $this->aliceApt)],
        [$this->admin, route('admin.expenses.show', $this->aliceExpense)],
        [$this->admin, route('admin.clients.index')],
        [$this->alice, route('client.home')],
        [$this->alice, route('client.properties.show', $this->aliceApt)],
        [$this->alice, route('client.expenses.show', [$this->aliceApt, $this->aliceExpense])],
        [$this->alice, route('client.announcements.show', $announcement)],
        [$this->alice, route('client.notifications.index')],
    ];

    foreach ($pages as [$user, $url]) {
        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x', false)
            ->assertSee(e('<script>alert(1)</script>'), false);
    }
});

test('WhatsApp links percent-encode the whole message', function () {
    $this->bob->update(['locale' => 'en']);
    $this->otherBuilding->update(['name' => "Tower & Co <b>\"x\"\nnext"]);

    $url = WhatsApp::reminderUrl($this->bobApt->fresh());

    expect($url)->toStartWith('https://wa.me/961')
        ->and(parse_url($url, PHP_URL_QUERY))->toMatch('/^text=[A-Za-z0-9%._~-]+$/')
        ->and(rawurldecode(Str::after($url, 'text=')))->toContain("Tower & Co <b>\"x\"\nnext");
});

// ---- Uploads ----

test('building photos: JPEG, PNG and WebP pass, stored under a random name', function () {
    Storage::fake('public');
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.property-form', ['property' => $this->building])
        ->set('photo', UploadedFile::fake()->image('../../evil name.php.png', 400, 300))
        ->call('save')
        ->assertHasNoErrors();

    $path = $this->building->fresh()->photo_path;
    expect($path)->toMatch('#^properties/[A-Za-z0-9]{40}\.png$#');
    Storage::disk('public')->assertExists($path);
});

test('building photos: SVG, a renamed non-image and files over 5 MB are refused', function (Closure $file) {
    Storage::fake('public');
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.property-form', ['property' => $this->building])
        ->set('photo', $file())
        ->call('save')
        ->assertHasErrors(['photo']);

    expect($this->building->fresh()->photo_path)->toBeNull();
})->with([
    'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    'svg named .png' => [fn () => UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    'php named .jpg' => [fn () => UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]);')],
    'gif' => [fn () => UploadedFile::fake()->image('anim.gif')],
    'too big' => [fn () => UploadedFile::fake()->image('big.jpg', 3000, 3000)->size(6000)],
]);

test('Livewire never previews an SVG upload', function () {
    expect(config('livewire.temporary_file_upload.preview_mimes'))->not->toContain('svg');
});

// ---- Web Push ----

test('the VAPID private key only comes from the environment', function () {
    expect(file_exists(config_path('webpush.php')))->toBeFalse()
        ->and(file_get_contents(base_path('vendor/laravel-notification-channels/webpush/config/webpush.php')))->toContain("env('VAPID_PRIVATE_KEY')")
        ->and(file_get_contents(base_path('.env.example')))->toMatch('/^VAPID_PRIVATE_KEY=$/m');
});

test('an owner can only remove their own push subscription', function () {
    $this->bob->updatePushSubscription('https://fcm.googleapis.com/fcm/send/bob-device', 'key', 'auth');
    $this->alice->updatePushSubscription('https://fcm.googleapis.com/fcm/send/alice-device', 'key', 'auth');

    $this->actingAs($this->alice)
        ->deleteJson(route('client.push-subscriptions.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/bob-device'])
        ->assertNoContent();
    expect($this->bob->pushSubscriptions()->count())->toBe(1);

    $this->deleteJson(route('client.push-subscriptions.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/alice-device'])
        ->assertNoContent();
    expect($this->alice->pushSubscriptions()->count())->toBe(0);
});

test('only owners can save or remove push subscriptions, and only for themselves', function () {
    $this->actingAs($this->admin)
        ->postJson(route('client.push-subscriptions.store'), ['endpoint' => 'https://push.example.com/x', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
        ->assertForbidden();
    $this->deleteJson(route('client.push-subscriptions.destroy'), ['endpoint' => 'https://push.example.com/x'])->assertForbidden();

    auth()->logout();
    $this->postJson(route('client.push-subscriptions.store'), ['endpoint' => 'https://push.example.com/x', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
        ->assertUnauthorized();

    // The subscription is always saved on the logged-in owner: there is no user id to send.
    $this->actingAs($this->alice)
        ->postJson(route('client.push-subscriptions.store'), ['endpoint' => 'https://push.example.com/x', 'keys' => ['p256dh' => 'k', 'auth' => 'a'], 'user_id' => $this->bob->id])
        ->assertNoContent();
    expect($this->alice->pushSubscriptions()->count())->toBe(1)
        ->and($this->bob->pushSubscriptions()->count())->toBe(0);
});

test('a push payload holds only its receiver\'s own data and a link back into the app', function () {
    config(['webpush.vapid.public_key' => 'pub', 'webpush.vapid.private_key' => 'priv']);

    $notification = new NewExpense($this->aliceExpense, $this->aliceApt, 30_00);
    $notification->id = (string) Str::uuid();
    $payload = $notification->toWebPush($this->alice)->toArray();

    expect(json_encode($payload))->toContain('$30.00')->not->toContain('Bob')
        ->and($payload['data'])->toBe(['url' => '/my/notifications/'.$notification->id]);
});

test('opening a notification never redirects to another site', function () {
    $notification = DatabaseNotification::create([
        'id' => (string) Str::uuid(),
        'type' => NewAnnouncement::class,
        'notifiable_type' => $this->alice->getMorphClass(),
        'notifiable_id' => $this->alice->id,
        'data' => ['kind' => 'announcement', 'text' => 'x', 'url' => '/\\evil.example.com'],
    ]);

    $this->actingAs($this->alice)->get(route('client.notifications.open', $notification->id))
        ->assertRedirect(route('client.notifications.index', [], false));
});

// ---- Headers ----

test('responses carry clickjacking and sniffing protection headers', function () {
    $this->get(route('login'))
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

// ---- Mass assignment ----

test('role, ids and money snapshots cannot be mass assigned', function () {
    $user = new User(['name' => 'X', 'role' => 'admin', 'username' => 'x', 'phone' => '03000000', 'password' => 'p']);
    expect($user->role)->toBeNull();

    $expense = new Expense(['total_area' => '1.00', 'title' => 'T']);
    expect($expense->total_area)->toBeNull();

    foreach ([Announcement::class, Property::class, Property::class, Expense::class, Payment::class, Charge::class, User::class] as $model) {
        $instance = new $model;
        expect($instance->getFillable())->not->toBeEmpty()->not->toContain('id')
            ->and($instance->getGuarded())->not->toBe([]);
    }
});
