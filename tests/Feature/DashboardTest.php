<?php

use App\Enums\ContractType;
use App\Enums\Region;
use App\Enums\ServiceFrequency;
use App\Enums\ServiceSubtype;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\AdminSummary;
use App\Support\Dashboard;
use App\Support\MainNav;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| The admin Dashboard: every figure across client accounts, rentals, renewals, maintenance, services and petty cash,
| filtered by region and client.
|
| Two regions: a building in Beirut (Nadine and Karim own a unit each) and Nadine's villa in Keserwan.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Beirut'));

    $this->admin = User::factory()->admin()->create(['name' => 'Georges Admin', 'locale' => 'en']);
    $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khoury', 'locale' => 'en']);
    $this->karim = User::factory()->client()->create(['name' => 'Karim Fares']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence', 'region' => Region::Beirut]);
    $this->unit = Property::factory()->unitOf($this->building, $this->nadine)->create(['name' => '1B', 'area' => 100]);
    $this->karimUnit = Property::factory()->unitOf($this->building, $this->karim)->create(['name' => '2A', 'area' => 300]);
    $this->villa = Property::factory()->standalone($this->nadine)->create(['name' => 'Villa Faqra', 'region' => Region::Keserwan]);

    $this->actingAs($this->admin);

    // Charged: $400 on the building in December (100 + 300), $1,000 on the villa in November.
    $shared = Expense::create(['property_id' => $this->building->id, 'title' => 'Elevator', 'amount_cents' => 40000, 'expense_date' => '2026-12-02']);
    $shared->recalculateCharges();
    $roof = Expense::create(['property_id' => $this->villa->id, 'title' => 'Roof', 'amount_cents' => 100000, 'split_mode' => 'manual', 'expense_date' => '2026-11-20']);
    $roof->chargeManually([$this->villa->id => 100000]);

    // Paid: Nadine $150 on her unit in December (credit $50), $300 on the villa in March.
    Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 15000, 'payment_date' => '2026-12-05', 'method' => 'cash']);
    Payment::create(['property_id' => $this->villa->id, 'amount_cents' => 30000, 'payment_date' => '2026-03-05', 'method' => 'cash']);
});

function dashboard(?Region $region = null, ?User $client = null): Dashboard
{
    return new Dashboard($region, $client);
}

/** Two leases: the villa ($1,200 a month) and Karim's unit ($200 a month), each partly paid. */
function rentalsFor(object $test): void
{
    $tenant = User::factory()->tenant()->create(['name' => 'Omar Itani']);
    $other = User::factory()->tenant()->create(['name' => 'Lina Sabbagh']);

    $villa = makeLease(['property_id' => $test->villa->id, 'tenant_id' => $tenant->id], [1440000]);
    $flat = makeLease(['property_id' => $test->karimUnit->id, 'tenant_id' => $other->id, 'renews_on' => '2027-01-15'], [240000]);

    // All of January to October paid; November unpaid on both, December $500 paid on the villa.
    foreach ([$villa, $flat] as $lease) {
        foreach ($lease->installments()->where('due_on', '<', '2026-11-01')->get() as $installment) {
            payRent($installment, $installment->amount_cents, '2026-10-01');
        }
    }
    payRent($villa->installments()->whereDate('due_on', '2026-12-01')->sole(), 50000, '2026-12-03');
}

test('client accounts: owed, credit, charged and collected, the same total as on the home', function () {
    $all = dashboard()->accounts();

    // Unit 1B: 100 - 150 = -50; unit 2A: 300; villa: 1,000 - 300 = 700.
    expect($all['outstanding'])->toBe(100000)
        ->and($all['outstanding'])->toBe(AdminSummary::make()->outstandingCents)
        ->and($all['credit'])->toBe(5000)
        ->and($all['owing'])->toBe(2)
        ->and($all['total'])->toBe(3)
        ->and($all['charged_month'])->toBe(40000)
        ->and($all['charged_year'])->toBe(140000)
        ->and($all['collected_month'])->toBe(15000)
        ->and($all['collected_year'])->toBe(45000)
        ->and([$all['clients'], $all['buildings'], $all['units'], $all['standalone']])->toBe([2, 1, 2, 1])
        ->and($all['top']->pluck('id')->all())->toBe([$this->villa->id, $this->karimUnit->id]);
});

test('the region filter takes a unit where its building is', function () {
    $beirut = dashboard(Region::Beirut)->accounts();
    $keserwan = dashboard(Region::Keserwan)->accounts();

    expect([$beirut['outstanding'], $beirut['charged_month'], $beirut['collected_month'], $beirut['total']])->toBe([30000, 40000, 15000, 2])
        ->and([$keserwan['outstanding'], $keserwan['charged_month'], $keserwan['collected_year'], $keserwan['total'], $keserwan['buildings']])->toBe([70000, 0, 30000, 1, 0])
        ->and(dashboard(Region::Akkar)->accounts()['total'])->toBe(0);
});

test('the client filter takes what they own, together with a region', function () {
    $nadine = dashboard(client: $this->nadine)->accounts();

    expect([$nadine['outstanding'], $nadine['credit'], $nadine['total'], $nadine['clients'], $nadine['buildings']])->toBe([70000, 5000, 2, 1, 1])
        ->and(dashboard(Region::Beirut, $this->nadine)->accounts()['outstanding'])->toBe(0)
        ->and(dashboard(Region::Keserwan, $this->karim)->accounts()['total'])->toBe(0);
});

test('rent: due this month, overdue, collected and what is left to collect', function () {
    rentalsFor($this);

    $all = dashboard()->rentals();
    // December: $1,200 + $200 due, $500 paid. Overdue: November in full and December's rest (due on the 1st).
    expect([$all['active'], $all['due_month'], $all['due_month_paid'], $all['due_month_left']])->toBe([2, 140000, 50000, 90000])
        ->and($all['overdue'])->toBe(230000)
        ->and($all['overdue_count'])->toBe(4)
        ->and($all['collected_month'])->toBe(50000)
        ->and($all['to_collect'])->toHaveCount(2);

    $beirut = dashboard(Region::Beirut)->rentals();
    expect([$beirut['active'], $beirut['due_month'], $beirut['overdue'], $beirut['collected_month']])->toBe([1, 20000, 40000, 0]);

    $nadine = dashboard(client: $this->nadine)->rentals();
    expect([$nadine['due_month'], $nadine['overdue'], $nadine['collected_month']])->toBe([120000, 190000, 50000]);
});

test('renewals: leases by their property, client contracts in every region where the client has one', function () {
    rentalsFor($this);
    Contract::create(['client_id' => $this->karim->id, 'type' => ContractType::Yearly, 'starts_on' => '2026-01-01', 'renews_on' => '2027-01-01']);
    Contract::create(['client_id' => $this->nadine->id, 'type' => ContractType::Yearly, 'starts_on' => '2026-06-01', 'renews_on' => '2027-06-01']);

    $count = fn (Dashboard $d): array => [$d->renewals()['leases']->count(), $d->renewals()['contracts']->count()];

    expect($count(dashboard()))->toBe([2, 1])
        ->and($count(dashboard(Region::Beirut)))->toBe([1, 1])
        // The villa's lease; Karim has nothing in Keserwan.
        ->and($count(dashboard(Region::Keserwan)))->toBe([1, 0])
        ->and($count(dashboard(client: $this->nadine)))->toBe([1, 0]);
});

test('maintenance: open by status, urgent first, and costs not charged', function () {
    $make = fn (Property $place, array $attributes = []) => MaintenanceRequest::create($attributes + [
        'property_id' => $place->id, 'category' => 'electrical', 'description' => 'Fix it',
    ]);
    $make($this->building, ['status' => 'in_progress', 'cost_cents' => 8000]);
    $urgent = $make($this->villa, ['priority' => 'urgent']);
    $make($this->unit, ['status' => 'completed']);
    $make($this->karimUnit, ['status' => 'closed']);

    $all = dashboard()->maintenance();
    expect([$all['open'], $all['urgent'], $all['completed'], $all['uncharged'], $all['uncharged_count']])->toBe([2, 1, 1, 8000, 1])
        ->and($all['by_status'])->toBe(['submitted' => 1, 'received' => 0, 'assigned' => 0, 'in_progress' => 1])
        ->and($all['list']->first()->id)->toBe($urgent->id);

    expect(dashboard(Region::Beirut)->maintenance()['open'])->toBe(1)
        // The building's common areas belong to no client.
        ->and(dashboard(client: $this->nadine)->maintenance())->toMatchArray(['open' => 1, 'completed' => 1, 'uncharged' => 0]);
});

test('services by type: active, due and done this year, filtered like the rest', function () {
    $make = function (array $for, ServiceSubtype $subtype, ?string $next) {
        $service = Service::create($for + ['subtype' => $subtype, 'frequency' => ServiceFrequency::Monthly]);
        $service->planNext($next);

        return $service;
    };
    $done = fn (Service $service, string $on, int $cents) => ServiceItem::create(['service_id' => $service->id, 'due_on' => $on, 'done_on' => $on, 'amount_cents' => $cents]);

    $cleaning = $make(['property_id' => $this->building->id], ServiceSubtype::Cleaning, '2026-12-16');
    $fees = $make(['property_id' => $this->villa->id], ServiceSubtype::MunicipalityFees, '2027-03-01');
    $legal = $make(['client_id' => $this->karim->id], ServiceSubtype::Registration, '2026-12-01');
    $done($cleaning, '2026-11-16', 6000);
    $done($fees, '2026-02-01', 9000);
    $done($fees, '2025-02-01', 7000);

    $all = dashboard()->services();
    expect([$all['active'], $all['due'], $all['done'], $all['cents']])->toBe([3, 2, 2, 15000])
        ->and($all['types']['caring'])->toMatchArray(['active' => 1, 'due' => 1, 'done' => 1, 'cents' => 6000])
        ->and($all['types']['follow_up'])->toMatchArray(['active' => 1, 'due' => 0, 'done' => 1, 'cents' => 9000])
        ->and($all['types']['legal'])->toMatchArray(['active' => 1, 'due' => 1])
        // Never charged, whatever the year.
        ->and([$all['uncharged'], $all['uncharged_count']])->toBe([22000, 3]);

    // Karim's own service counts where Karim has a property.
    expect(dashboard(Region::Beirut)->services())->toMatchArray(['active' => 2, 'due' => 2, 'cents' => 6000])
        ->and(dashboard(Region::Keserwan)->services())->toMatchArray(['active' => 1, 'due' => 0, 'cents' => 9000])
        ->and(dashboard(client: $this->karim)->services())->toMatchArray(['active' => 1, 'due' => 1, 'cents' => 0]);
});

test('petty cash is the whole company, whatever the filters', function () {
    $maya = User::factory()->admin()->create(['name' => 'Maya Saab']);
    $entry = fn (string $kind, int $cents, string $date, User $holder) => PettyCashEntry::create(['holder_id' => $holder->id, 'kind' => $kind, 'amount_cents' => $cents, 'entry_date' => $date, 'description' => 'Bulbs']);

    $entry('given', 50000, '2026-12-01', $maya);
    $entry('spent', 6000, '2026-12-10', $maya)->forceFill(['status' => 'approved'])->save();
    $entry('spent', 1000, '2026-12-11', $maya);
    $entry('spent', 2500, '2026-04-01', $this->admin)->forceFill(['status' => 'approved'])->save();

    foreach ([dashboard(), dashboard(Region::Akkar, $this->karim)] as $figures) {
        expect($figures->pettyCash())->toMatchArray([
            'in_hand' => 44000, 'owed' => 2500, 'pending' => 1000, 'pending_count' => 1,
            'given_month' => 50000, 'spent_month' => 6000, 'spent_year' => 8500,
        ]);
    }
});

test('the page shows the figures and the filters stay in the address', function () {
    rentalsFor($this);

    $this->get(route('admin.dashboard'))->assertOk()
        ->assertSee('As of 14 December 2026')
        ->assertSee('Services by type')
        ->assertSee('$3,300.00')   // Total owed: $1,000 accounts + $2,300 rent.
        ->assertSee('Rent due in December')
        ->assertDontSee('Petty cash is not tied');

    Livewire::withQueryParams(['region' => 'keserwan', 'client' => (string) $this->nadine->id])
        ->test('pages::admin.dashboard')
        ->assertSet('region', 'keserwan')
        ->assertSee('Petty cash is not tied to a property or client')
        ->assertSee('Only this client’s properties.')
        ->assertDontSee('Sahat Residence')
        ->call('clear')
        ->assertSet('region', '')->assertSet('client', '')
        ->assertSee('Sahat Residence')
        ->set('region', 'beirut')
        ->assertDontSee('Villa Faqra');
});

test('an unknown region or client in the address is ignored', function () {
    Livewire::withQueryParams(['region' => 'atlantis', 'client' => (string) $this->admin->id])
        ->test('pages::admin.dashboard')
        ->assertSet('region', '')
        ->assertSet('client', '');
});

test('it reads in Arabic, right to left', function () {
    rentalsFor($this);
    $this->admin->update(['locale' => 'ar']);

    $this->get(route('admin.dashboard'))->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('لوحة المتابعة')
        ->assertSee('الخدمات حسب النوع')
        ->assertSee('إجمالي المستحق');
});

test('an empty company has a Dashboard too', function () {
    Property::query()->whereNotNull('building_id')->get()->each(fn (Property $p) => $p->charges()->delete());

    Livewire::test('pages::admin.dashboard')
        ->set('region', 'akkar')
        ->assertSee('No open requests.')
        ->assertSee('No renewals coming up.')
        ->assertOk();
});

test('it is for admins only, linked from the sidebar, the home and the phone avatar menu', function () {
    $item = collect(MainNav::items($this->admin))->firstWhere('label', 'Dashboard');
    expect($item['href'])->toBe(route('admin.dashboard'))
        ->and(array_column(MainNav::tabs($this->admin), 'label'))->not->toContain('Dashboard')
        ->and(array_column(MainNav::items($this->nadine), 'label'))->not->toContain('Dashboard');

    $this->get(route('admin.home'))->assertOk()
        ->assertSee('data-test="dashboard-link"', false)
        ->assertSee('data-test="menu-dashboard"', false);

    foreach ([$this->nadine, User::factory()->tenant()->create(), User::factory()->concierge()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
    }

    auth()->logout();
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});
