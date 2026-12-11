<?php

use App\Models\Lease;
use App\Models\Property;
use App\Models\RentInstallment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| The rent schedule made from a lease: periods every 1, 3, 6 or 12 months, the rent of each lease year,
| rounding that never loses a cent, a period cut short, and terms fixed once rent is paid.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create();
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Tenant']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'area' => 120]);
    $this->actingAs($this->admin);
});

function rentSchedule(string $start, string $end, int $frequency, array $rents): array
{
    return Lease::schedule(CarbonImmutable::parse($start), CarbonImmutable::parse($end), $frequency, $rents);
}

test('each frequency splits the year rent into equal installments due at the start of each period', function (int $frequency, int $count, int $amount) {
    $rows = rentSchedule('2026-01-01', '2026-12-31', $frequency, [1 => 240000]);

    expect($rows)->toHaveCount($count)
        ->and(array_unique(array_column($rows, 'amount_cents')))->toBe([$amount])
        ->and(array_sum(array_column($rows, 'amount_cents')))->toBe(240000)
        ->and($rows[0])->toMatchArray(['period_from' => '2026-01-01', 'due_on' => '2026-01-01'])
        ->and(end($rows)['period_to'])->toBe('2026-12-31');
})->with([
    'monthly' => [1, 12, 20000],
    'quarterly' => [3, 4, 60000],
    'half-yearly' => [6, 2, 120000],
    'yearly' => [12, 1, 240000],
]);

test('the rent changes with the lease year', function () {
    $rows = rentSchedule('2026-03-15', '2028-03-14', 3, [1 => 240000, 2 => 300000]);

    expect($rows)->toHaveCount(8)
        ->and(array_column(array_slice($rows, 0, 4), 'amount_cents'))->toBe([60000, 60000, 60000, 60000])
        ->and(array_column(array_slice($rows, 4), 'amount_cents'))->toBe([75000, 75000, 75000, 75000])
        ->and($rows[4]['period_from'])->toBe('2027-03-15')
        ->and($rows[1]['period_to'])->toBe('2026-09-14');
});

test('cents that do not divide evenly go to the last installment of the year', function () {
    $rows = rentSchedule('2026-01-01', '2026-12-31', 1, [1 => 250000]);

    expect(array_column(array_slice($rows, 0, 11), 'amount_cents'))->each->toBe(20833)
        ->and($rows[11]['amount_cents'])->toBe(20837)
        ->and(array_sum(array_column($rows, 'amount_cents')))->toBe(250000);
});

test('a period cut short by the end date costs its share by days', function () {
    // 18 months paid yearly: the second period is half a year.
    $rows = rentSchedule('2026-01-01', '2027-06-30', 12, [1 => 240000, 2 => 240000]);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['amount_cents'])->toBe(240000)
        ->and($rows[1]['period_to'])->toBe('2027-06-30')
        ->and($rows[1]['amount_cents'])->toBe((int) round(240000 * 181 / 365));
});

test('the lease form saves the lease and makes its schedule, one rent per lease year', function () {
    Livewire::test('pages::admin.lease-form')
        ->set('property_id', (string) $this->unit->id)
        ->set('tenant_id', (string) $this->tenant->id)
        ->set('starts_on', '2027-01-01')
        ->assertSet('ends_on', '2027-12-31')
        ->assertSet('renews_on', '2027-12-31')
        ->set('ends_on', '2028-12-31')
        ->assertCount('rents', 2)
        ->set('frequency_months', '3')
        ->set('rents.0', '2400')
        ->set('rents.1', '3000')
        ->set('signed_on', '2026-12-01')
        ->set('notes', 'Key with the concierge')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $lease = Lease::sole();
    expect($lease->rentByYear())->toBe([1 => 240000, 2 => 300000])
        ->and($lease->frequency_months)->toBe(3)
        ->and($lease->signed_on->toDateString())->toBe('2026-12-01')
        ->and($lease->installments()->pluck('amount_cents')->all())->toBe([60000, 60000, 60000, 60000, 75000, 75000, 75000, 75000]);
});

test('the form previews the schedule before saving', function () {
    Livewire::test('pages::admin.lease-form')
        ->set('starts_on', '2027-01-01')
        ->set('frequency_months', '6')
        ->set('rents.0', '2400')
        ->assertSee('2 installments')
        ->assertSee('$1,200.00');
});

test('a new tenant can be added with the lease and gets an invite link', function () {
    Livewire::test('pages::admin.lease-form')
        ->set('property_id', (string) $this->unit->id)
        ->set('tenantMode', 'new')
        ->set('tenant_name', 'Maya Saad')
        ->set('tenant_phone', '70 123 456')
        ->set('rents.0', '1800')
        ->call('save')
        ->assertHasNoErrors();

    $maya = User::firstWhere('phone', '70123456');
    expect($maya->isTenant())->toBeTrue()
        ->and($maya->username)->toBe('tenant70123456')
        ->and($maya->accountStatus())->toBe('invited')
        ->and(Lease::sole()->tenant_id)->toBe($maya->id)
        ->and(session('setup_link.'.$maya->id))->not->toBeNull();
});

test('a lease needs a property that can be rented, a tenant and a rent; the end comes after the start', function () {
    Livewire::test('pages::admin.lease-form')
        ->set('property_id', (string) $this->building->id)
        ->set('rents.0', '')
        ->set('ends_on', '2026-01-01')
        ->call('save')
        ->assertHasErrors(['property_id', 'tenant_id', 'rents.0', 'ends_on']);

    expect(Lease::count())->toBe(0);
});

test('two leases of the same property may not overlap', function () {
    makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);

    Livewire::test('pages::admin.lease-form')
        ->set('property_id', (string) $this->unit->id)
        ->set('tenant_id', (string) $this->tenant->id)
        ->set('starts_on', '2027-06-01')
        ->set('rents.0', '2400')
        ->call('save')
        ->assertHasErrors(['starts_on']);

    expect(Lease::count())->toBe(1);
});

test('editing a lease without payments makes a new schedule', function () {
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id], [240000]);
    expect($lease->installments()->count())->toBe(12);

    Livewire::test('pages::admin.lease-form', ['lease' => $lease])
        ->assertSet('rents', ['2400.00'])
        ->set('frequency_months', '12')
        ->set('rents.0', '3000')
        ->call('save')
        ->assertHasNoErrors();

    expect($lease->installments()->pluck('amount_cents')->all())->toBe([300000]);
});

test('once rent is paid, the terms are fixed: only signing date, renewal date and notes change', function () {
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id], [240000]);
    payRent($lease->installments()->first(), 20000);

    Livewire::test('pages::admin.lease-form', ['lease' => $lease])
        ->assertSee('Rent was already paid on this lease.')
        ->set('frequency_months', '12')
        ->set('rents.0', '9999')
        ->set('renews_on', '2026-11-30')
        ->set('notes', 'Wants to renew')
        ->call('save')
        ->assertHasNoErrors();

    $lease->refresh();
    expect($lease->frequency_months)->toBe(1)
        ->and($lease->rentByYear())->toBe([1 => 240000])
        ->and($lease->renews_on->toDateString())->toBe('2026-11-30')
        ->and($lease->notes)->toBe('Wants to renew')
        ->and(RentInstallment::where('lease_id', $lease->id)->count())->toBe(12);

    expect(fn () => $lease->generateInstallments())->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('a lease without payments can be deleted with its schedule; one with payments cannot', function () {
    $empty = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31']);
    $paid = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id]);
    payRent($paid->installments()->first(), 20000);

    Livewire::test('pages::admin.lease', ['lease' => $empty])->call('delete')->assertRedirect(route('admin.rentals.index'));
    Livewire::test('pages::admin.lease', ['lease' => $paid])->assertDontSee('Delete lease')->call('delete')->assertForbidden();

    expect(Lease::pluck('id')->all())->toBe([$paid->id])
        ->and(RentInstallment::where('lease_id', $empty->id)->count())->toBe(0);
});
