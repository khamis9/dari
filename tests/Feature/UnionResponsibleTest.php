<?php

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Expense;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Notifications\MaintenanceStatusChanged;
use App\Support\MainNav;
use App\Support\Portfolio;
use App\Support\WhatsApp;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
| The building responsible of the owners' union: added in Building contacts by name and phone, a client or not, for
| one building or more. Reads units, announcements and maintenance; the accounts of a building only while the admin's
| switch for that building is on.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Beirut'));
    Storage::fake('local');

    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->second = Property::factory()->create(['name' => 'Cedars Building']);
    $this->other = Property::factory()->create(['name' => 'Marina Tower']);

    $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khoury', 'phone' => '03111222', 'locale' => 'en']);
    $this->karim = User::factory()->client()->create(['name' => 'Karim Fares', 'phone' => '70333444', 'locale' => 'en']);
    $this->unit = Property::factory()->unitOf($this->building, $this->nadine)->create(['name' => '1B', 'floor' => 1, 'area' => 100]);
    $this->karimUnit = Property::factory()->unitOf($this->building, $this->karim)->create(['name' => '2A', 'floor' => 2, 'area' => 300]);
    $this->secondUnit = Property::factory()->unitOf($this->second, $this->karim)->create(['name' => '5D', 'area' => 80]);
    $this->otherUnit = Property::factory()->unitOf($this->other, $this->karim)->create(['name' => 'Skyloft', 'area' => 90]);
    $this->villa = Property::factory()->standalone($this->nadine)->create(['name' => 'Villa Faqra']);

    // 400.00 split 100 / 300, of which Nadine paid 70.00; what one client alone is charged; another building's.
    $this->diesel = unionExpense($this->building, 'Generator diesel', 40000);
    $this->fee = unionExpense($this->unit, 'Yearly contract fee', 5500);
    $this->secondExpense = unionExpense($this->second, 'Cedars paint', 12300);
    $this->otherExpense = unionExpense($this->other, 'Marina pump', 65400);
    $this->payment = Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 7000, 'payment_date' => '2026-12-02', 'method' => 'cash', 'notes' => 'SECRET payment note']);
    $this->otherPayment = Payment::create(['property_id' => $this->otherUnit->id, 'amount_cents' => 1700, 'payment_date' => '2026-12-02', 'method' => 'cash']);

    $this->notice = Announcement::create(['property_id' => $this->building->id, 'title' => 'Water cut on Thursday', 'body' => 'From 9 to 1.', 'announcement_date' => '2026-12-05']);
    $this->otherNotice = Announcement::create(['property_id' => $this->other->id, 'title' => 'Marina notice', 'body' => 'x', 'announcement_date' => '2026-12-05']);
    $this->personal = Announcement::create(['client_id' => $this->nadine->id, 'title' => 'Your balcony', 'body' => 'Fixed.', 'announcement_date' => '2026-12-06']);

    $this->salim = User::factory()->unionResponsible()->create(['name' => 'Salim Barakat', 'phone' => '03999000', 'locale' => 'en']);
});

function unionExpense(Property $property, string $title, int $cents): Expense
{
    $expense = Expense::create(['property_id' => $property->id, 'title' => $title, 'amount_cents' => $cents, 'split_mode' => $property->isBuilding() ? 'area' : 'manual', 'expense_date' => '2026-12-01']);
    $property->isBuilding() ? $expense->recalculateCharges() : $expense->chargeManually([$property->id => $cents]);

    return $expense;
}

/** Make $user the owners' union responsible of $building. */
function appoint(User $user, Property $building, bool $seesAccounts = false): void
{
    $building->forceFill(['union_responsible_id' => $user->id, 'union_sees_accounts' => $seesAccounts])->save();
}

function unionContacts(Property $building)
{
    return Livewire::actingAs(test()->admin)->test('building-contacts', ['building' => $building->fresh()]);
}

function addUnion(Property $building, string $name, string $phone)
{
    return unionContacts($building)->call('edit', 'union')->set('unionName', $name)->set('unionPhone', $phone)->call('saveUnion');
}

/** No amount in any form: formatted, plain digits, or in the Livewire data of the page. */
function expectNoMoney(string $html): void
{
    $found = collect(['/.{0,60}\$\s?\d.{0,20}/', '/.{0,60}(?<!\d)(40000|10000|30000|8500|38500|7000|5500|12300)(?!\d).{0,20}/', '/.{0,60}(?<!\d)(400|100|300|85|385|70|55|123)\.00/', '/.{0,60}(Generator diesel|Yearly contract fee|amount_cents|SECRET|building-totals|panel-expenses|panel-payments)/'])
        ->flatMap(fn (string $pattern): array => preg_match($pattern, $html, $match) === 1 ? [trim($match[0])] : []);

    expect($found->all())->toBe([]);
}

function unionSnapshot(TestResponse $response, string $component): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $response->getContent(), $matches);

    return collect($matches[1])->map(fn (string $s): string => html_entity_decode($s, ENT_QUOTES))
        ->first(fn (string $s): bool => json_decode($s, true)['memo']['name'] === $component) ?? throw new RuntimeException("No {$component} on the page");
}

function unionLivewire(string $snapshot, string $method = '$refresh'): TestResponse
{
    return test()->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => $method, 'params' => []]]]],
    ]);
}

describe('adding', function () {
    test('by name and phone, with the same WhatsApp invite; the switch starts off', function () {
        $this->actingAs($this->admin)->get(route('admin.buildings.show', $this->building))->assertOk()
            ->assertSee('data-test="add-concierge"', false)->assertSee('data-test="add-representative"', false)->assertSee('data-test="add-union"', false)
            ->assertDontSee('data-test="union-sees-accounts"', false);

        $component = addUnion($this->building, 'Samir Nader', '03 777 888')->assertHasNoErrors();

        $samir = User::firstWhere('phone', '03777888');
        expect($samir)->role->toBe(Role::UnionResponsible)->username->toBe('responsible03777888')->name->toBe('Samir Nader')
            ->and($samir->accountStatus())->toBe('invited')
            ->and($this->building->fresh())->union_responsible_id->toBe($samir->id)->union_sees_accounts->toBeFalse()
            ->and($component->get('unionInviteUrl'))->toStartWith('https://wa.me/9613777888?text=');
        $component->assertSee('Samir Nader')->assertSee('data-test="send-union-invite"', false)
            ->assertSee('data-test="union-sees-accounts"', false)->assertSet('seesAccounts', false)
            ->assertSee(route('admin.responsibles.show', $samir), false);
    });

    test('the same phone at another building is the same person: one account, no new invite', function () {
        appoint($this->salim, $this->building);
        $password = $this->salim->password;

        $component = addUnion($this->second, 'Salim Barakat', '03 999 000')->assertHasNoErrors();

        expect($component->get('unionInviteUrl'))->toBeNull()
            ->and($this->second->fresh()->union_responsible_id)->toBe($this->salim->id)
            ->and($this->building->fresh()->union_responsible_id)->toBe($this->salim->id)
            ->and(User::where('phone', '03999000')->count())->toBe(1)
            ->and($this->salim->fresh()->password)->toBe($password)
            ->and($this->salim->responsibleBuildings()->count())->toBe(2);
    });

    test('a client keeps their one account, name, password and home, and gets this on top of it', function () {
        $before = $this->nadine->fresh()->only(['name', 'username', 'password', 'role']);
        $users = User::count();

        $component = addUnion($this->building, 'Another spelling', '+961 3 111 222')->assertHasNoErrors();

        expect($component->get('unionInviteUrl'))->toBeNull()
            ->and($this->building->fresh()->union_responsible_id)->toBe($this->nadine->id)
            ->and($this->nadine->fresh()->only(['name', 'username', 'password', 'role']))->toEqual($before)
            ->and(User::count())->toBe($users);
        $component->assertSee(route('admin.clients.show', $this->nadine), false);

        $this->actingAs($this->nadine->fresh())->get('/dashboard')->assertRedirect('/my');
        $this->get(route('client.home'))->assertOk()->assertSee('data-test="portfolio-card"', false)->assertSee(route('contact.home'), false);
        $this->get(route('contact.home'))->assertOk()->assertSee('data-test="portfolio"', false);
    });

    test('the phone of a keeper, a tenant or an admin is refused', function (string $role) {
        $user = User::factory()->{$role}()->create(['phone' => '71555666']);

        addUnion($this->building, 'X', '71 555 666')->assertHasErrors(['unionPhone']);

        expect($this->building->fresh()->union_responsible_id)->toBeNull()->and($user->fresh()->name)->not->toBe('X');
    })->with(['concierge', 'tenant', 'admin']);

    test('someone responsible who becomes a client keeps their account and their buildings', function () {
        appoint($this->salim, $this->building, true);
        $password = $this->salim->password;

        // A new unit in Marina Tower, for a new client with that phone.
        Livewire::actingAs($this->admin)->test('pages::admin.property-form', ['building' => $this->other])
            ->set('name', '9F')->set('area', '120')->set('floor', '9')
            ->set('clientMode', 'new')->set('client_name', 'Salim Barakat')->set('client_phone', '03 999 000')
            ->call('save')->assertHasNoErrors();

        $salim = $this->salim->fresh();
        expect($salim->role)->toBe(Role::Client)
            ->and($salim->password)->toBe($password)
            ->and($salim->properties()->sole()->name)->toBe('9F')
            ->and($this->building->fresh())->union_responsible_id->toBe($salim->id)->union_sees_accounts->toBeTrue()
            ->and(User::where('phone', '03999000')->count())->toBe(1);
        $this->actingAs($salim)->get(route('client.home'))->assertOk()->assertSee('data-test="portfolio-card"', false);
    });

    test('only the admin adds, switches and removes', function () {
        appoint($this->salim, $this->building);

        foreach ([$this->salim, $this->nadine] as $user) {
            Livewire::actingAs($user)->test('building-contacts', ['building' => $this->building])->assertForbidden();
        }

        // Replaying the admin's own page as the responsible: refused too.
        $snapshot = unionSnapshot($this->actingAs($this->admin)->get(route('admin.buildings.show', $this->building))->assertOk(), 'building-contacts');
        auth()->logout();
        $this->actingAs($this->salim);
        $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [['snapshot' => $snapshot, 'updates' => ['seesAccounts' => true], 'calls' => []]],
        ])->assertForbidden();
        expect($this->building->fresh()->union_sees_accounts)->toBeFalse();
    });
});

describe('the switch', function () {
    test('it is saved as soon as it is switched, for that building only', function () {
        appoint($this->salim, $this->building);
        appoint($this->salim, $this->second);

        unionContacts($this->building)->set('seesAccounts', true);
        expect($this->building->fresh()->union_sees_accounts)->toBeTrue()
            ->and($this->second->fresh()->union_sees_accounts)->toBeFalse();

        unionContacts($this->building)->assertSet('seesAccounts', true)->set('seesAccounts', false);
        expect($this->building->fresh()->union_sees_accounts)->toBeFalse();
    });

    test('it goes back to off when the person is replaced or removed, not when they are only saved again', function () {
        appoint($this->salim, $this->building, true);

        addUnion($this->building, 'Salim B.', '03 999 000')->assertHasNoErrors();
        expect($this->building->fresh()->union_sees_accounts)->toBeTrue()->and($this->salim->fresh()->name)->toBe('Salim B.');

        addUnion($this->building, 'Someone Else', '71 222 333')->assertHasNoErrors()->assertSet('seesAccounts', false);
        expect($this->building->fresh()->union_sees_accounts)->toBeFalse();

        $this->building->refresh()->forceFill(['union_sees_accounts' => true])->save();
        unionContacts($this->building)->call('removeUnion')->assertDontSee('data-test="union-sees-accounts"', false);
        expect($this->building->fresh())->union_sees_accounts->toBeFalse()->union_responsible_id->toBeNull();
    });

    test('a page opened before the person was replaced cannot open the accounts to the new one', function () {
        appoint($this->salim, $this->building);
        $stale = unionContacts($this->building);

        appoint($this->karim, $this->building);
        $stale->set('seesAccounts', true)->assertSet('seesAccounts', false);

        expect($this->building->fresh()->union_sees_accounts)->toBeFalse();
    });

    test('removed from their last building they cannot log in; a client always can', function () {
        appoint($this->salim, $this->building);
        appoint($this->salim, $this->second);

        unionContacts($this->building)->call('removeUnion');
        expect($this->salim->fresh()->isDeactivated())->toBeFalse();
        addUnion($this->second, 'Nadine', '03 111 222')->assertHasNoErrors();
        expect($this->salim->fresh()->isDeactivated())->toBeTrue();

        unionContacts($this->second)->call('removeUnion');
        expect($this->nadine->fresh()->isDeactivated())->toBeFalse();

        // Back later: the same account, with a new setup link.
        $component = addUnion($this->building, 'Salim Barakat', '03 999 000')->assertHasNoErrors();
        expect($this->salim->fresh()->isDeactivated())->toBeFalse()->and($component->get('unionInviteUrl'))->not->toBeNull();
    });
});

describe('the portfolio', function () {
    beforeEach(function () {
        appoint($this->salim, $this->building, true);
        appoint($this->salim, $this->second);
    });

    test('their home: who they are, how many buildings and units, a card per building, money only where it is open', function () {
        $this->actingAs($this->salim)->get('/dashboard')->assertRedirect('/building');

        $html = $this->get(route('contact.home'))->assertOk()
            ->assertSee('Salim Barakat')->assertSee('03 999 000')->assertSee('Building responsible, owners\' union')
            ->assertSee('Sahat Residence')->assertSee('Cedars Building')->assertDontSee('Marina Tower')
            ->assertSee('Water cut on Thursday')->assertDontSee('Marina notice')->assertDontSee('Your balcony')
            ->getContent();

        expect($html)->toMatch('/data-test="portfolio-buildings">2</')->toMatch('/data-test="portfolio-units">3</')
            ->and(substr_count($html, 'data-test="portfolio-building"'))->toBe(2)
            ->and(substr_count($html, 'data-test="portfolio-due"'))->toBe(1)
            // Sahat owes 85.00 + 300.00. Cedars' 123.00 is never sent.
            ->and($html)->toContain('$385.00')->not->toContain('123.00')->not->toContain('12300');
    });

    test('the admin sees the same portfolio on their page, a client\'s on the client\'s page', function () {
        $page = $this->actingAs($this->admin)->get(route('admin.responsibles.show', $this->salim))->assertOk()
            ->assertSee('Salim Barakat')->assertSee('Sahat Residence')->assertSee('Cedars Building')->assertDontSee('Marina Tower')
            ->assertSee('Accounts: visible')->assertSee('Accounts: hidden')->assertSee('$385.00')->assertDontSee('123.00')->getContent();
        expect($page)->toMatch('/data-test="portfolio-buildings">2</')->toMatch('/data-test="portfolio-units">3</');

        // This page is theirs only: a client's portfolio is on the client's page, once they have one.
        $this->get(route('admin.responsibles.show', $this->nadine))->assertNotFound();
        $this->get(route('admin.clients.show', $this->nadine))->assertOk()->assertDontSee('data-test="portfolio"', false);
        appoint($this->nadine, $this->other);
        $this->get(route('admin.clients.show', $this->nadine))->assertOk()->assertSee('data-test="portfolio"', false)->assertSee('Marina Tower');
    });

    test('the admin gives access from that page', function () {
        $page = Livewire::actingAs($this->admin)->test('pages::admin.responsible', ['responsible' => $this->salim])->call('createTemporaryPassword');
        expect(Hash::check($page->get('temporaryPassword'), $this->salim->fresh()->password))->toBeTrue();
        expect($page->call('sendSetupLink')->get('inviteUrl'))->toStartWith('https://wa.me/9613999000?text=');

        Livewire::actingAs($this->nadine)->test('pages::admin.responsible', ['responsible' => $this->salim])->assertForbidden();
    });

    test('with no building left it says so', function () {
        Property::query()->update(['union_responsible_id' => null]);

        $this->actingAs($this->salim)->get(route('contact.home'))->assertOk()->assertSee('No buildings at the moment.');
    });
});

describe('inside a building, accounts closed', function () {
    beforeEach(function () {
        appoint($this->salim, $this->building);
        $this->actingAs($this->salim);
    });

    test('units with their clients, announcements and maintenance, and no amount or phone anywhere', function () {
        $request = MaintenanceRequest::create(['property_id' => $this->karimUnit->id, 'requester_id' => $this->karim->id, 'category' => 'electrical', 'description' => 'No light', 'cost_cents' => 5500, 'notes' => 'SECRET cost note']);

        foreach (['', '?tab=announcements', '?tab=maintenance', '?tab=expenses', '?tab=payments'] as $query) {
            $response = $this->get(route('contact.buildings.show', $this->building).$query)->assertOk()
                ->assertSee('1B')->assertSee('2A')->assertSee('Nadine Khoury')->assertSee('Karim Fares')
                ->assertSee('Water cut on Thursday')->assertSee('No light')->assertDontSee('Your balcony')->assertDontSee('Skyloft');
            expectNoMoney($response->getContent());
            expect($response->getContent())->not->toContain('111 222')->not->toContain('3111222')->not->toContain('333 444')->not->toContain('70333444');
        }

        expectNoMoney($this->get(route('contact.home'))->assertOk()->getContent());
        expectNoMoney($this->get(route('maintenance.index'))->assertOk()->getContent());
        expectNoMoney($this->get(route('maintenance.show', $request))->assertOk()->assertDontSee('SECRET')->getContent());
        $this->get(route('contact.announcements.show', [$this->building, $this->notice]))->assertOk()->assertSee('From 9 to 1.');
    });

    test('an expense\'s link is a 404, and asking the page for the accounts is refused', function () {
        $this->get(route('contact.expenses.show', [$this->building, $this->diesel]))->assertNotFound();

        foreach (['expenses', 'payments', 'dueCents'] as $figure) {
            $page = Livewire::test('pages::contact.building', ['building' => $this->building])->instance();
            expect(fn () => $page->{$figure})->toThrow(AuthorizationException::class);
        }
    });
});

describe('inside a building, accounts open', function () {
    beforeEach(function () {
        appoint($this->salim, $this->building, true);
        appoint($this->salim, $this->second);
    });

    test('its expenses, payments, what each unit owes and the totals, the same figures the admin has', function () {
        $admin = Livewire::actingAs($this->admin)->test('pages::admin.building', ['building' => $this->building])->instance();
        $page = Livewire::actingAs($this->salim)->test('pages::contact.building', ['building' => $this->building]);

        expect($page->instance()->units->mapWithKeys(fn (Property $u) => [$u->name => $u->balanceCents()])->all())->toBe(['1B' => 8500, '2A' => 30000])
            ->and($page->instance()->units->every(fn (Property $u): bool => $u->balanceCents() === Property::find($u->id)->balanceCents()))->toBeTrue()
            ->and($page->instance()->dueCents)->toBe(38500)
            ->and($page->instance()->dueCents)->toBe(Property::dueCents($this->building->units))
            ->and(Portfolio::of($this->salim)->dueFor($this->building->fresh()))->toBe(38500)
            ->and($page->instance()->totalArea)->toBe($admin->totalArea);

        $this->actingAs($this->salim)->get(route('contact.buildings.show', $this->building))->assertOk()
            ->assertSee('data-test="building-totals"', false)->assertSee('$85.00')->assertSee('$300.00')
            ->assertSee('Generator diesel')->assertSee('$400.00')->assertSee('$70.00')->assertSee('03 111 222')
            // The payment's note is the admin's; the fee is in the balance and never named.
            ->assertDontSee('SECRET')->assertDontSee('Yearly contract fee')->assertDontSee('$55.00')
            ->assertDontSee('Marina pump')->assertDontSee('Cedars paint');
    });

    test('an expense opens with each unit\'s share', function () {
        $this->actingAs($this->salim)->get(route('contact.expenses.show', [$this->building, $this->diesel]))->assertOk()
            ->assertSee('Generator diesel')->assertSee('$100.00')->assertSee('$300.00');
    });

    test('never what one unit alone is charged, another building\'s expense, or one of a building still closed', function () {
        $this->actingAs($this->salim);

        $this->get(route('contact.expenses.show', [$this->building, $this->fee]))->assertNotFound();
        $this->get(route('contact.expenses.show', [$this->building, $this->otherExpense]))->assertNotFound();
        $this->get(route('contact.expenses.show', [$this->building, $this->secondExpense]))->assertNotFound();
        $this->get(route('contact.expenses.show', [$this->second, $this->secondExpense]))->assertNotFound();
        $this->get(route('contact.expenses.show', [$this->unit, $this->fee]))->assertNotFound();
        expectNoMoney($this->get(route('contact.buildings.show', $this->second))->assertOk()->getContent());
    });

    test('turned off while their pages are open: the next request and every link close at once', function () {
        $this->actingAs($this->salim);
        $building = unionSnapshot($this->get(route('contact.buildings.show', $this->building))->assertOk()->assertSee('$400.00'), 'pages::contact.building');
        $expense = unionSnapshot($this->get(route('contact.expenses.show', [$this->building, $this->diesel]))->assertOk(), 'pages::contact.expense');
        unionLivewire($expense)->assertOk();

        unionContacts($this->building)->set('seesAccounts', false);
        $this->actingAs($this->salim->fresh());

        expectNoMoney(stripslashes(unionLivewire($building)->assertOk()->getContent()));
        unionLivewire($expense)->assertNotFound();
        expectNoMoney($this->get(route('contact.buildings.show', $this->building).'?tab=expenses')->assertOk()->getContent());
        $this->get(route('contact.expenses.show', [$this->building, $this->diesel]))->assertNotFound();
        expectNoMoney($this->get(route('contact.home'))->assertOk()->getContent());
    });

    test('taken off the building, its pages close at once too', function () {
        $snapshot = unionSnapshot($this->actingAs($this->salim)->get(route('contact.buildings.show', $this->building))->assertOk(), 'pages::contact.building');

        appoint($this->karim, $this->building, true);

        unionLivewire($snapshot)->assertNotFound();
        $this->get(route('contact.buildings.show', $this->building))->assertNotFound();
        $this->get(route('contact.expenses.show', [$this->building, $this->diesel]))->assertNotFound();
    });
});

test('no receipt or statement PDF, with the switch on or off', function (bool $on) {
    appoint($this->salim, $this->building, $on);
    $lease = makeLease(['property_id' => $this->karimUnit->id, 'tenant_id' => User::factory()->tenant()->create()->id]);
    $rent = payRent($lease->installments[0], 5000);
    $this->actingAs($this->salim);

    foreach ([
        route('documents.receipt', $this->payment),
        route('documents.receipt', $this->otherPayment),
        route('documents.statements.property', $this->unit),
        route('documents.statements.client', $this->nadine),
        route('documents.rent-receipt', $rent),
    ] as $url) {
        expect($this->get($url)->status())->toBeIn([403, 404]);
    }

    // Nor a link to one on their pages.
    $this->get(route('contact.buildings.show', $this->building))->assertOk()->assertDontSee('/documents/', false)->assertDontSee('/d/receipts', false)->assertDontSee('/d/statements', false);
})->with(['on' => true, 'off' => false]);

test('a client who is also responsible always sees their own account, whatever the switch says', function (bool $on) {
    appoint($this->nadine, $this->building, $on);
    $this->actingAs($this->nadine);

    $this->get(route('client.home'))->assertOk()->assertSee('$85.00');
    $this->get(route('client.properties.show', $this->unit))->assertOk()->assertSee('$85.00')->assertSee('Yearly contract fee');
    $this->get(route('client.expenses.show', [$this->unit, $this->diesel]))->assertOk()->assertSee('$100.00');
    $this->get(route('documents.receipt', $this->payment))->assertOk();
    $this->get(route('documents.statements.property', $this->unit))->assertOk();
    $this->get(route('documents.statements.client', $this->nadine))->assertOk();

    // The other client's account and unit stay closed; the building page follows the switch.
    $this->get(route('client.properties.show', $this->karimUnit))->assertNotFound();
    expect($this->get(route('documents.statements.property', $this->karimUnit))->status())->toBeIn([403, 404]);
    $building = $this->get(route('contact.buildings.show', $this->building))->assertOk();
    $on ? $building->assertSee('$300.00') : expectNoMoney($building->getContent());
})->with(['on' => true, 'off' => false]);

test('never another building, a property page, contracts, rentals, services, petty cash or the dashboard', function (bool $on) {
    appoint($this->salim, $this->building, $on);
    $tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad']);
    $lease = makeLease(['property_id' => $this->karimUnit->id, 'tenant_id' => $tenant->id]);
    $service = Service::create(['property_id' => $this->building->id, 'type' => 'maintenance', 'subtype' => 'electrical', 'title' => 'Pump service', 'frequency' => 'one_time', 'amount_cents' => 6600]);
    $entry = PettyCashEntry::create(['holder_id' => $this->admin->id, 'kind' => 'given', 'amount_cents' => 9000, 'entry_date' => '2026-12-01']);
    $attachment = $entry->attachments()->create(['path' => 'attachments/a.pdf', 'name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 10]);
    $photo = $this->personal->photos()->create(['kind' => 'gallery', 'path' => UploadedFile::fake()->image('b.jpg')->store('announcements', 'local'), 'position' => 0]);
    $elsewhere = MaintenanceRequest::create(['property_id' => $this->otherUnit->id, 'requester_id' => $this->karim->id, 'category' => 'electrical', 'description' => 'Elsewhere']);
    $this->actingAs($this->salim);

    foreach ([
        // Other buildings and what is in them.
        route('contact.buildings.show', $this->other), route('contact.buildings.show', $this->unit), route('contact.buildings.show', $this->villa),
        route('contact.announcements.show', [$this->other, $this->otherNotice]), route('contact.announcements.show', [$this->building, $this->personal]),
        route('announcement-photos.show', $photo), route('maintenance.show', $elsewhere),
        // Property pages, clients and their contracts.
        route('client.home'), route('client.properties.show', $this->unit), route('client.properties.show', $this->villa),
        route('admin.home'), route('admin.dashboard'), route('admin.buildings.show', $this->building), route('admin.properties.show', $this->unit),
        route('admin.expenses.show', $this->diesel), route('admin.payments.create', $this->unit), route('admin.payments.edit', $this->payment), route('admin.receipts.index'),
        route('admin.clients.index'), route('admin.clients.show', $this->nadine), route('admin.responsibles.show', $this->salim),
        // Rentals, services, petty cash, their documents, admin maintenance.
        route('admin.rentals.index'), route('admin.leases.show', $lease), route('admin.tenants.show', $tenant), route('tenant.home'), route('tenant.leases.show', $lease),
        route('admin.services.index'), route('admin.services.show', $service), route('admin.tracking.index'),
        route('admin.petty-cash.index'), route('admin.petty-cash.show', $entry), route('admin.attachments.show', $attachment), route('admin.maintenance.index'),
    ] as $url) {
        expect($this->get($url)->status())->toBeIn([403, 404], $url);
    }

    // Nothing of them on the pages that do open.
    foreach ([route('contact.home'), route('contact.buildings.show', $this->building), route('maintenance.index'), route('maintenance.create')] as $url) {
        $this->get($url)->assertOk()->assertDontSee('Rami Haddad')->assertDontSee('Marina')->assertDontSee('Villa Faqra')
            ->assertDontSee('Pump service')->assertDontSee('Yearly contract fee')->assertDontSee('/admin', false);
    }
})->with(['on' => true, 'off' => false]);

test('read only: their building page has nothing to change', function () {
    appoint($this->salim, $this->building, true);

    $html = $this->actingAs($this->salim)->get(route('contact.buildings.show', $this->building))->assertOk()->getContent();
    expect($html)->not->toMatch('/wire:(submit|click|model)/');

    $public = collect((new ReflectionClass(Livewire::test('pages::contact.building', ['building' => $this->building])->instance()))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->reject(fn (ReflectionMethod $m): bool => str_starts_with($m->class, 'Livewire\\') || $m->getAttributes(Livewire\Attributes\Computed::class) !== [])
        ->filter(fn (ReflectionMethod $m): bool => $m->getDeclaringClass()->getName() !== Livewire\Component::class && ! str_starts_with((string) $m->getFileName(), base_path('vendor')))
        ->map->getName()->values()->all();
    expect(array_diff($public, ['mount', 'hydrate', 'render', '__construct']))->toBe([]);
});

describe('maintenance', function () {
    beforeEach(fn () => appoint($this->salim, $this->building));

    test('they send a request for their building or its units, and only there', function () {
        $this->actingAs($this->salim)->get(route('contact.buildings.show', $this->building))->assertOk()
            ->assertSee(route('maintenance.create', ['property' => $this->building->id]), false);
        expect(Property::query()->reportableBy($this->salim)->orderBy('name')->pluck('name')->all())->toBe(['1B', '2A', 'Sahat Residence']);

        // Opened from the building, it is already chosen.
        Livewire::withQueryParams(['property' => $this->building->id])->actingAs($this->salim)->test('pages::maintenance.create')
            ->assertSet('property_id', (string) $this->building->id)
            ->set('category', 'electrical')->set('description', 'The gate light is out')
            ->call('save')->assertHasNoErrors();
        $request = MaintenanceRequest::sole();
        expect($request->property_id)->toBe($this->building->id)->and($request->requester_id)->toBe($this->salim->id);

        // Another building in the address or in the form: not chosen, refused.
        Livewire::withQueryParams(['property' => $this->other->id])->actingAs($this->salim)->test('pages::maintenance.create')
            ->assertSet('property_id', '')
            ->set('property_id', (string) $this->other->id)->set('category', 'electrical')->set('description', 'x')
            ->call('save')->assertHasErrors(['property_id']);
        expect(MaintenanceRequest::count())->toBe(1);

        // The admin sees who sent it, by the full name of the role.
        $this->actingAs($this->admin)->get(route('admin.maintenance.show', $request))->assertOk()
            ->assertSee('Salim Barakat')->assertSee('Building responsible, owners\' union');
    });

    test('they are told when it moves forward', function () {
        Notification::fake();
        $request = MaintenanceRequest::create(['property_id' => $this->building->id, 'requester_id' => $this->salim->id, 'category' => 'electrical', 'description' => 'Gate']);

        $request->update(['status' => 'assigned', 'assigned_to' => 'Tony']);
        MaintenanceStatusChanged::sendFor($request);

        Notification::assertSentTo($this->salim, MaintenanceStatusChanged::class);
        $this->actingAs($this->salim)->get(route('client.notifications.index'))->assertOk();
        expect(array_column(MainNav::items($this->salim), 'label'))->toContain('Maintenance');
    });

    test('a tenant\'s request does not say that the unit is rented', function () {
        $tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
        makeLease(['property_id' => $this->karimUnit->id, 'tenant_id' => $tenant->id]);
        $request = MaintenanceRequest::create(['property_id' => $this->karimUnit->id, 'requester_id' => $tenant->id, 'category' => 'sanitary', 'description' => 'Tap']);

        $this->actingAs($this->salim)->get(route('maintenance.show', $request))->assertOk()
            ->assertSee('From the unit')->assertDontSee('Rami Haddad')->assertDontSee('Tenant')->assertDontSee('123 456');
    });
});

test('the old plain name of the role is nowhere: one of the two full names is', function () {
    $company = 'مسؤول المبنى من الملّاك من قبل الشركة';
    $union = 'مسؤول المبنى من اتحاد الملّاك';
    $ar = json_decode(File::get(lang_path('ar.json')), true);
    expect($ar['Building responsible, appointed by the company'])->toBe($company)
        ->and($ar['Building responsible, owners\' union'])->toBe($union);

    $files = collect([resource_path('views'), lang_path(), app_path()])->flatMap(fn (string $dir) => File::allFiles($dir));
    foreach ($files as $file) {
        $text = File::get($file->getPathname());
        $plain = str_replace([$company, $union], '', $text);

        expect($plain)->not->toContain('مسؤول المبنى', $file->getFilename())
            ->not->toContain('مسؤول هذا المبنى', $file->getFilename())
            ->not->toContain('مسؤولو البنايات', $file->getFilename())
            ->not->toMatch('/building representative/i', $file->getFilename());

        // No translated text calls anyone "representative" (the code still does).
        preg_match_all("/(?:__|trans_choice)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $text, $matches);
        expect(collect($matches[1])->filter(fn (string $s): bool => stripos($s, 'representative') !== false)->all())->toBe([], $file->getFilename());
    }
    expect(collect($ar)->keys()->filter(fn (string $key): bool => stripos($key, 'representative') !== false)->all())->toBe([]);
});

test('the WhatsApp invite is the clients\' one', function () {
    $link = 'https://example.test/setup';

    expect(urldecode(WhatsApp::inviteUrl($this->salim, $link)))->toContain($link)->not->toContain('representative');
});

test('the company\'s responsible and the keeper see what they saw before: no units, clients or amounts', function () {
    $keeper = User::factory()->concierge()->create(['locale' => 'en']);
    $this->building->forceFill(['representative_id' => $this->karim->id, 'concierge_id' => $keeper->id, 'union_sees_accounts' => true])->save();

    foreach ([$this->karim, $keeper] as $user) {
        $response = $this->actingAs($user)->get(route('contact.buildings.show', $this->building))->assertOk()
            ->assertSee('Water cut on Thursday')->assertDontSee('Nadine Khoury')->assertDontSee('panel-units', false);
        expectNoMoney($response->getContent());
        $this->get(route('contact.expenses.show', [$this->building, $this->diesel]))->assertNotFound();
    }
    $this->get(route('contact.home'))->assertOk()->assertSee('Building keeper');
    $this->actingAs($this->karim)->get(route('contact.home'))->assertOk()->assertSee('Building responsible, appointed by the company');
});
