<?php

use App\Models\Property;
use App\Models\User;
use App\Support\AccountSetup;
use App\Support\MainNav;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| Tenants log in like clients (phone or username, a password they create from a setup link) and see only
| their own leases: terms, schedule, payments and receipts.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-02-10 10:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create();
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'username' => 'rami', 'phone' => '03123456', 'locale' => 'en']);
    $this->other = User::factory()->tenant()->create(['name' => 'Maya Saad']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'area' => 120]);
    $this->otherUnit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '4A', 'area' => 90]);
    $this->lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'frequency_months' => 3]);
    $this->otherLease = makeLease(['property_id' => $this->otherUnit->id, 'tenant_id' => $this->other->id]);
});

test('a tenant logs in with phone or username and lands on /rent', function () {
    $this->post(route('login.store'), ['login' => 'rami', 'password' => 'password'])->assertRedirect('/rent');
    auth()->logout();
    $this->post(route('login.store'), ['login' => '03 123 456', 'password' => 'password'])->assertRedirect('/rent');
});

test('the admin adds a tenant and sends the invite; the tenant creates a password from the link', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.tenant-form')
        ->set('name', 'Karim Nassar')
        ->set('phone', '71 222 333')
        ->call('save')
        ->assertHasNoErrors();

    $karim = User::firstWhere('phone', '71222333');
    expect($karim->isTenant())->toBeTrue()->and($karim->username)->toBe('tenant71222333');

    $page = Livewire::test('pages::admin.tenant', ['tenant' => $karim])->assertSee('Send invite on WhatsApp');
    expect($page->get('inviteUrl'))->toStartWith('https://wa.me/9617122233');

    auth()->logout();
    $link = AccountSetup::newLink($karim);
    $this->post($link, ['password' => 'karim-pass'])->assertRedirect('/rent');
    expect($karim->fresh()->accountStatus())->toBe('active');
});

test('tenant pages are only for tenants, and a tenant cannot open admin or client pages', function () {
    $this->actingAs($this->tenant);
    $this->get('/admin')->assertForbidden();
    $this->get('/my')->assertForbidden();
    $this->get(route('admin.rentals.index'))->assertForbidden();

    $this->actingAs($this->client)->get('/rent')->assertForbidden();
    // The tenant pages of the admin are for tenant accounts only.
    $this->actingAs($this->admin)->get(route('admin.tenants.show', $this->client))->assertNotFound();
});

test('the tenant home shows their lease and what is due, never another tenant\'s', function () {
    $this->actingAs($this->tenant);

    $this->get('/rent')->assertOk()
        ->assertSee('Sahat Residence')
        ->assertSee('Rent overdue')
        ->assertSee('$600.00')
        ->assertDontSeeText('4A');

    expect(array_column(MainNav::items($this->tenant), 'label'))->toBe(['Home', 'Maintenance', 'Notifications', 'Settings']);
});

test('a tenant sees their lease, schedule and receipts; another tenant\'s lease is a 404', function () {
    $payment = payRent($this->lease->installments()->first(), 25000);
    $this->actingAs($this->tenant);

    $this->get(route('tenant.leases.show', $this->lease))->assertOk()
        ->assertSee('Rent schedule')
        ->assertSee('Overdue')
        ->assertSee('left')
        ->assertSee(route('documents.rent-receipt', $payment))
        ->assertSee('$2,400.00');

    $this->get(route('tenant.leases.show', $this->otherLease))->assertNotFound();
    $this->get(route('documents.rent-receipt', $payment))->assertOk();
});

test('tenants have the notifications page and can turn on phone notifications', function () {
    $this->actingAs($this->tenant);

    $this->get(route('client.notifications.index'))->assertOk();
    $this->postJson(route('client.push-subscriptions.store'), [
        'endpoint' => 'https://push.example.test/abc',
        'keys' => ['p256dh' => 'key', 'auth' => 'token'],
    ])->assertSuccessful();

    expect($this->tenant->pushSubscriptions()->count())->toBe(1);
});
