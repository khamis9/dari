<?php

use App\Models\Announcement;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Georges']);
    $this->sahat = Property::factory()->create(['name' => 'Sahat Residence', 'location' => 'Sioufi Street']);
    $this->marina = Property::factory()->create(['name' => 'Marina Tower', 'location' => 'Jnah']);

    // Nadine is settled and active, Karim owes in two apartments, Rami is invited and has no apartment.
    $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khoury', 'phone' => '03111222', 'locale' => 'en']);
    $this->karim = User::factory()->client()->create(['name' => 'Karim Fares', 'phone' => '70333444', 'locale' => 'en']);
    $this->rami = User::factory()->client()->create(['name' => 'Rami Haddad', 'phone' => '71555666']);
    $this->rami->forceFill(['password_set_at' => null])->save();
    $this->nadine->forceFill(['password_set_at' => now()])->save();
    $this->karim->forceFill(['password_set_at' => now()])->save();

    $this->nadineApt = Property::create(['type' => 'apartment', 'building_id' => $this->sahat->id, 'owner_id' => $this->nadine->id, 'name' => '1B', 'area' => 100]);
    $this->karimApt = Property::create(['type' => 'apartment', 'building_id' => $this->sahat->id, 'owner_id' => $this->karim->id, 'name' => '3A', 'area' => 100]);
    $this->karimOther = Property::create(['type' => 'apartment', 'building_id' => $this->marina->id, 'owner_id' => $this->karim->id, 'name' => '4B', 'area' => 100]);

    $this->actingAs($this->admin);
});

/** Split $cents across a building's apartments. */
function chargeBuilding(Property $building, int $cents): void
{
    Expense::create(['property_id' => $building->id, 'title' => 'Diesel', 'amount_cents' => $cents, 'expense_date' => '2026-12-01'])->recalculateCharges();
}

function pay(Property $apartment, int $cents, string $date = '2026-12-02'): Payment
{
    return Payment::create(['property_id' => $apartment->id, 'amount_cents' => $cents, 'payment_date' => $date, 'method' => 'cash']);
}

describe('global search', function () {
    $found = fn (string $query): array => collect(Livewire::test('global-search')->set('query', $query)->instance()->groups)
        ->mapWithKeys(fn (array $group) => [$group['key'] => array_column($group['rows'], 'url')])
        ->all();

    test('groups clients, properties and units', function () use ($found) {
        expect($found('sahat'))->toBe([
            'clients' => [route('admin.clients.show', $this->karim), route('admin.clients.show', $this->nadine)],
            'properties' => [route('admin.buildings.show', $this->sahat)],
            'units' => [route('admin.properties.show', $this->nadineApt), route('admin.properties.show', $this->karimApt)],
        ]);
    });

    test('finds a standalone property by name, under properties', function () use ($found) {
        $villa = Property::factory()->standalone($this->nadine)->create(['name' => 'Villa Faqra', 'region' => 'keserwan']);

        expect($found('faqra'))->toBe([
            'clients' => [route('admin.clients.show', $this->nadine)],
            'properties' => [route('admin.properties.show', $villa)],
        ]);
    });

    test('matches every word, a phone number, an address and Arabic digits', function () use ($found) {
        expect($found('marina 4b')['units'])->toBe([route('admin.properties.show', $this->karimOther)])
            ->and($found('03 111')['clients'])->toBe([route('admin.clients.show', $this->nadine)])
            ->and($found('sioufi'))->toBe(['properties' => [route('admin.buildings.show', $this->sahat)]])
            ->and($found('٤B')['units'])->toBe([route('admin.properties.show', $this->karimOther)]);
    });

    test('shows nothing until something is typed, and says when nothing matches', function () {
        Livewire::test('global-search')
            ->assertDontSee('data-test="search-results"', false)
            ->set('query', '  % ')
            ->assertSet('query', '  % ')
            ->set('query', 'zzz')
            ->assertSee('No results.');
    });

    test('lists at most five per group and says there are more', function () {
        foreach (range(1, 7) as $n) {
            Property::factory()->create(['name' => "Cedar {$n}"]);
        }

        $component = Livewire::test('global-search')->set('query', 'cedar')->assertSee('More matches.');

        expect($component->instance()->groups[0]['rows'])->toHaveCount(5);
    });

    test('is on the admin home and the other admin pages, never for owners', function () {
        foreach ([route('admin.home'), route('admin.buildings.show', $this->sahat), route('admin.properties.show', $this->nadineApt)] as $url) {
            expect(substr_count($this->get($url)->assertOk()->getContent(), 'data-test="global-search"'))->toBe(1);
        }

        $this->actingAs($this->nadine)->get(route('client.home'))->assertOk()->assertDontSee('data-test="global-search"', false);
        Livewire::test('global-search')->assertForbidden();
    });
});

describe('admin home panels', function () {
    test('latest payments are the last five, newest first', function () {
        foreach (range(1, 6) as $day) {
            pay($this->nadineApt, $day * 100, "2026-12-0{$day}");
        }

        $component = Livewire::test('pages::admin.home')
            ->assertSeeInOrder(['Latest payments', '6 Dec', 'Nadine Khoury', 'Sahat Residence', '1B', '$6.00', '5 Dec'])
            ->assertDontSee('$1.00');

        expect($component->instance()->latestPayments)->toHaveCount(5);
    });

    test('recent announcements are the last three, a personal one with its owner', function () {
        foreach (['Oldest', 'Lift', 'Water'] as $i => $title) {
            Announcement::create(['property_id' => $this->sahat->id, 'title' => $title, 'body' => 'x', 'announcement_date' => '2026-12-0'.($i + 1)]);
        }
        Announcement::create(['client_id' => $this->karim->id, 'title' => 'Your keys', 'body' => 'x', 'announcement_date' => '2026-12-09']);

        Livewire::test('pages::admin.home')
            ->assertSeeInOrder(['Recent announcements', 'Your keys', 'Only for Karim Fares', 'Water', 'Sahat Residence', 'Lift'])
            ->assertDontSee('Oldest');
    });
});

describe('owners filters', function () {
    beforeEach(function () {
        chargeBuilding($this->sahat, 10000);
        chargeBuilding($this->marina, 3000);
        pay($this->nadineApt, 5000);
    });

    $names = fn ($component) => $component->instance()->owners->pluck('name')->all();

    test('All, Owing, Settled and Invited', function (string $filter, array $expected) use ($names) {
        expect($names(Livewire::test('pages::admin.clients')->call('show', $filter)))->toBe($expected);
    })->with([
        'all' => ['all', ['Karim Fares', 'Nadine Khoury', 'Rami Haddad']],
        'owing' => ['owing', ['Karim Fares']],
        'settled' => ['settled', ['Nadine Khoury', 'Rami Haddad']],
        'invited' => ['invited', ['Rami Haddad']],
    ]);

    test('the filter combines with the search and is read from the address', function () use ($names) {
        expect($names(Livewire::test('pages::admin.clients')->call('show', 'settled')->set('search', 'rami')))->toBe(['Rami Haddad']);

        $this->get(route('admin.clients.index', ['filter' => 'owing']))->assertOk()
            ->assertSee('Karim Fares')->assertDontSee('Nadine Khoury');

        $this->get(route('admin.clients.index', ['filter' => 'owing', 'q' => 'nadine']))->assertOk()
            ->assertSee('data-test="no-results"', false);

        Livewire::withQueryParams(['filter' => 'nonsense'])->test('pages::admin.clients')->assertSet('filter', 'all');
    });

    test('an empty filter says so, and the filters stay on the page', function () {
        $this->rami->forceFill(['password_set_at' => now()])->save();

        Livewire::test('pages::admin.clients')->call('show', 'invited')
            ->assertSee('No clients in this list.')
            ->assertSee('data-test="filter-all"', false);
    });
});

describe('owners table WhatsApp action', function () {
    $message = function (?string $url): string {
        return rawurldecode((string) parse_url((string) $url, PHP_URL_QUERY));
    };

    $links = function (string $html): array {
        preg_match_all('/href="(https:\/\/wa\.me\/[^"]*)"[^>]*?data-test="whatsapp-(reminder|chat)"/s', $html, $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn (array $row) => [substr(parse_url($row[1], PHP_URL_PATH), 1) => [$row[2], html_entity_decode($row[1])]])->all();
    };

    test('a reminder when owing, otherwise a plain chat link', function () use ($links, $message) {
        chargeBuilding($this->marina, 3000);

        $found = $links($this->get(route('admin.clients.index'))->assertOk()->getContent());

        expect($found['96170333444'][0])->toBe('reminder')
            ->and($message($found['96170333444'][1]))->toContain('Apartment: 4B')->toContain('Remaining balance: $30.00')
            ->and($found['9613111222'])->toBe(['chat', 'https://wa.me/9613111222']);
    });

    test('an owner owing on several apartments gets one message listing each', function () use ($links, $message) {
        chargeBuilding($this->sahat, 10000);
        chargeBuilding($this->marina, 3000);

        $found = $links($this->get(route('admin.clients.index'))->assertOk()->getContent());

        expect($message($found['96170333444'][1]))
            ->toContain("Building: Sahat Residence\nApartment: 3A\nRemaining balance: \$50.00")
            ->toContain("Building: Marina Tower\nApartment: 4B\nRemaining balance: \$30.00");
    });
});
