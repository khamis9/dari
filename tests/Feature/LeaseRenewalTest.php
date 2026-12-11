<?php

use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| Renewing a lease: the next period from the current lease, with new terms. The old lease, its schedule,
| payments and receipts stay; the two are linked both ways.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 10:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create();
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'phone' => '03123456', 'locale' => 'en']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'area' => 120]);
    $this->lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'frequency_months' => 3, 'signed_on' => '2025-12-20'], [240000]);
    payRent($this->lease->installments()->first(), 60000);
    $this->actingAs($this->admin);
});

test('renew opens the form with the next period, the same tenant, property and frequency, and last year\'s rent', function () {
    Livewire::test('pages::admin.lease-form', ['renewing' => $this->lease])
        ->assertSet('renewing.id', $this->lease->id)
        ->assertSet('starts_on', '2027-01-01')
        ->assertSet('ends_on', '2027-12-31')
        ->assertSet('renews_on', '2027-12-31')
        ->assertSet('frequency_months', '3')
        ->assertSet('rents', ['2400.00'])
        ->assertSee('Renew lease');
});

test('renewing creates the next lease with new terms and keeps the old one as it was', function () {
    $this->get(route('admin.leases.renew', $this->lease))->assertOk()->assertSee('Renew lease');

    Livewire::test('pages::admin.lease-form', ['renewing' => $this->lease])
        ->assertSet('starts_on', '2027-01-01')
        ->assertSet('rents', ['2400.00'])
        ->set('ends_on', '2028-12-31')
        ->set('rents.0', '2700')
        ->set('rents.1', '3000')
        ->call('save')
        ->assertHasNoErrors();

    $next = Lease::where('previous_lease_id', $this->lease->id)->sole();
    expect($next->rentByYear())->toBe([1 => 270000, 2 => 300000])
        ->and($next->tenant_id)->toBe($this->tenant->id)
        ->and($next->starts_on->toDateString())->toBe('2027-01-01')
        ->and($next->installments()->count())->toBe(8);

    $old = $this->lease->fresh();
    expect($old->status())->toBe('renewed')
        ->and($old->renewalIsDue())->toBeFalse()
        ->and($old->installments()->count())->toBe(4)
        ->and($old->payments()->count())->toBe(1);

    // Linked both ways on the lease pages.
    Livewire::test('pages::admin.lease', ['lease' => $old])->assertSee('Renewed by')->assertDontSee('Renew lease');
    Livewire::test('pages::admin.lease', ['lease' => $next])->assertSee('Previous lease');

    // A renewed lease cannot be renewed again.
    $this->get(route('admin.leases.renew', $old))->assertNotFound();
});

test('a lease renewing within 60 days shows the renewal reminder on WhatsApp, in the tenant\'s language', function () {
    Livewire::test('pages::admin.lease', ['lease' => $this->lease])
        ->assertSee('Send renewal reminder')
        ->assertSee('Renewal due');

    $text = rawurldecode(WhatsApp::leaseRenewalUrl($this->lease->fresh()));
    expect(WhatsApp::leaseRenewalUrl($this->lease->fresh()))->toStartWith('https://wa.me/9613123456?text=')
        ->and($text)->toContain('Hello Rami')
        ->and($text)->toContain('Apartment: 3B')
        ->and($text)->toContain('31 December 2026');
});
