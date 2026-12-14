<?php

use App\Enums\Region;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Support\MainNav;
use App\Support\WhatsApp;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| The rentals list (like the company's Excel sheet), its filters and search, the Rentals section in the
| navigation, the admin home panels and the global search.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 10:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create(['name' => 'Nadine Owner']);
    $this->rami = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'phone' => '03123456', 'locale' => 'en']);
    $this->maya = User::factory()->tenant()->create(['name' => 'Maya Saad', 'phone' => '70111222']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence', 'region' => Region::Metn]);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'area' => 120, 'floor' => 3]);
    $this->villa = Property::factory()->standalone($this->client)->create(['name' => 'Villa Faqra', 'region' => Region::Keserwan]);

    // Rami: quarterly, two years, renews in 2027; the November quarter... nothing paid since August.
    $this->ramiLease = makeLease([
        'property_id' => $this->unit->id, 'tenant_id' => $this->rami->id, 'frequency_months' => 3,
        'starts_on' => '2026-02-01', 'ends_on' => '2028-01-31', 'renews_on' => '2028-01-31', 'signed_on' => '2026-01-20', 'notes' => 'Pays at the office',
    ], [240000, 300000]);
    foreach ($this->ramiLease->installments->take(3) as $paid) {
        payRent($paid, 60000);
    }
    // Maya: monthly, all paid up to December; renews 31 Dec 2026 (within 60 days).
    $this->mayaLease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->maya->id], [360000]);
    foreach ($this->mayaLease->installments->take(11) as $paid) {
        payRent($paid, 30000);
    }
    // An old lease of the villa, renewed by Maya's: past.
    $this->oldLease = makeLease(['property_id' => $this->villa->id, 'tenant_id' => $this->maya->id, 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31'], [300000]);
    foreach ($this->oldLease->installments as $paid) {
        payRent($paid, 25000, '2025-06-01');
    }
    $this->mayaLease->forceFill(['previous_lease_id' => $this->oldLease->id])->save();

    $this->actingAs($this->admin);
});

test('Rentals is a section of the admin navigation', function () {
    expect(array_column(MainNav::items($this->admin), 'label'))->toBe(['Properties', 'Clients', 'Rentals', 'Maintenance', 'Services', 'Dashboard', 'Settings']);

    $this->get(route('admin.leases.show', $this->ramiLease))->assertOk();
    expect(collect(MainNav::items($this->admin))->firstWhere('active', true)['label'])->toBe('Rentals');
});

test('the list shows the sheet\'s columns: tenant, region, property, floor, area, dates, rent, method, next due, notes', function () {
    $this->get(route('admin.rentals.index'))->assertOk()
        ->assertSeeInOrder(['Tenant', 'Region', 'Property', 'Floor', 'Area', 'Signed', 'Renewal', 'Rent', 'Payment', 'Next due', 'Notes'])
        ->assertSee('Rami Haddad')
        ->assertSee('Metn')
        ->assertSee('Sahat Residence · Apartment 3B')
        ->assertSee('120 m²')
        ->assertSee('20 Jan 2026')
        ->assertSee('31 Jan 2028')
        ->assertSee('Year 1 $2,400 · Year 2 $3,000')
        ->assertSee('Every 3 months')
        ->assertSee('Cash')
        ->assertSee('1 Nov 2026')
        ->assertSee('Pays at the office')
        ->assertSee('Villa Faqra');
});

test('filters: current, due soon, overdue, renewal within 60 days, past', function () {
    $ids = fn (string $filter) => Livewire::test('pages::admin.rentals')->call('show', $filter)->instance()->leases->modelKeys();

    expect($ids('current'))->toEqualCanonicalizing([$this->ramiLease->id, $this->mayaLease->id])
        ->and($ids('overdue'))->toBe([$this->ramiLease->id])
        ->and($ids('due_soon'))->toBe([])
        ->and($ids('renewal'))->toBe([$this->mayaLease->id])
        ->and($ids('past'))->toBe([$this->oldLease->id]);

    $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Beirut'));
    expect($ids('due_soon'))->toBe([$this->mayaLease->id]);
});

test('search by tenant, phone, property or building', function () {
    $find = fn (string $q) => Livewire::test('pages::admin.rentals')->set('search', $q)->instance()->leases->modelKeys();

    expect($find('rami'))->toBe([$this->ramiLease->id])
        ->and($find('03 123 456'))->toBe([$this->ramiLease->id])
        ->and($find('٧٠١١١'))->toBe([$this->mayaLease->id])
        ->and($find('faqra'))->toBe([$this->mayaLease->id])
        ->and($find('sahat 3b'))->toBe([$this->ramiLease->id])
        ->and($find('nobody'))->toBe([]);
});

test('each lease with rent due has a WhatsApp reminder in the tenant\'s language', function () {
    $html = $this->get(route('admin.rentals.index'))->getContent();
    expect($html)->toContain('data-test="whatsapp-rent-reminder"');

    $text = rawurldecode(WhatsApp::rentReminderUrl($this->ramiLease->load(['installments' => fn ($q) => $q->withSum('payments', 'amount_cents')])));
    expect($text)->toContain('Hello Rami')
        ->and($text)->toContain('Amount still due: $600.00')
        ->and($text)->toContain('1 November 2026');
});

test('the admin home shows rent due and lease renewals, with WhatsApp buttons', function () {
    $home = Livewire::test('pages::admin.home');

    expect($home->instance()->rentDue->modelKeys())->toBe([$this->ramiLease->id])
        ->and($home->instance()->leaseRenewals->modelKeys())->toBe([$this->mayaLease->id]);

    $html = $this->get(route('admin.home'))->getContent();
    expect($html)->toContain('data-test="rent-due-desktop"')
        ->toContain('data-test="lease-renewals-desktop"')
        ->toContain('data-test="rent-due-whatsapp"')
        ->toContain('data-test="lease-renewal-whatsapp"');
});

test('the global search finds tenants by name or phone and leases by property', function () {
    $groups = fn (string $q) => collect(Livewire::test('global-search')->set('query', $q)->instance()->groups)->keyBy('key');

    $byName = $groups('maya');
    expect($byName['tenants']['rows'][0]['url'])->toBe(route('admin.tenants.show', $this->maya))
        ->and($byName['leases']['rows'])->toHaveCount(2);

    expect($groups('03123')['tenants']['rows'][0]['title'])->toBe('Rami Haddad');
    expect($groups('٠٣١٢٣')['tenants']['rows'][0]['title'])->toBe('Rami Haddad');

    $byProperty = $groups('sahat 3b');
    expect($byProperty['leases']['rows'][0]['url'])->toBe(route('admin.leases.show', $this->ramiLease))
        ->and($byProperty->has('tenants'))->toBeFalse();
});

test('the global search is for the admin only', function () {
    $this->actingAs($this->rami);

    Livewire::test('global-search')->assertForbidden();
});

test('the lease page shows the terms, the schedule and the payments', function () {
    Livewire::test('pages::admin.lease', ['lease' => $this->ramiLease])
        ->assertSee('Rami Haddad')
        ->assertSee('Rent schedule')
        ->assertSee('Overdue')
        ->assertSee('Record rent payment')
        ->assertSee('Send rent reminder')
        ->assertSee('Client: Nadine Owner')
        ->assertSee('Year 2');

    expect(Lease::count())->toBe(3);
});
