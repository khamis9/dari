<?php

use App\Enums\Role;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/*
| Local demo: `php artisan demo:seed`, and the app behind a Cloudflare quick tunnel (TRUSTED_PROXIES=*).
*/

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

$tunnel = ['HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_HOST' => 'demo-abc.trycloudflare.com', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5'];

it('generates https urls behind the tunnel when proxies are trusted', function () use ($tunnel) {
    config(['app.trusted_proxies' => '*']);

    $html = $this->withServerVariables($tunnel)->get('/login')->assertOk()->getContent();

    expect($html)
        ->toContain('https://demo-abc.trycloudflare.com/manifest')
        ->not->toContain('http://demo-abc.trycloudflare.com')
        ->not->toContain('http://localhost');
});

it('does not trust forwarded headers when no proxy is trusted', function () use ($tunnel) {
    config(['app.trusted_proxies' => null]);

    expect($this->withServerVariables($tunnel)->get('/login')->assertOk()->getContent())
        ->not->toContain('trycloudflare.com');
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:seed')->expectsOutputToContain('Refusing to run')->assertFailed();

    expect(User::count())->toBe(0);
});

it('needs a demo password', function () {
    config(['building.demo.password' => null]);

    $this->artisan('demo:seed')->expectsOutputToContain('DEMO_PASSWORD')->assertFailed();
});

it('seeds consistent demo data through the real services', function () {
    Storage::fake('public');
    Storage::fake('local');
    config([
        'building.admin' => ['name' => 'Admin', 'username' => 'boss', 'phone' => '03111222', 'password' => 'secret-pass'],
        'building.demo' => ['owner_phone' => '03 555 666', 'password' => 'demo-pass'],
    ]);

    $this->artisan('demo:seed', ['--no-wipe' => true])->assertSuccessful();

    expect(Property::query()->buildings()->count())->toBe(3)
        ->and(Property::query()->standalone()->count())->toBe(1)
        ->and(User::where('username', 'boss')->value('role'))->toBe(Role::Admin)
        ->and(User::where('username', 'demo')->value('phone'))->toBe('03555666');

    // Every expense is split exactly, and one client has apartments in two buildings.
    foreach (Expense::with('charges')->get() as $expense) {
        expect($expense->charges->sum('amount_cents'))->toBe($expense->amount_cents);
    }
    expect(Property::where('owner_id', User::where('username', 'georges.haddad')->value('id'))->distinct()->count('building_id'))->toBe(2)
        ->and(Payment::count())->toBeGreaterThan(0)
        ->and(Payment::where('payment_date', '>', now('Asia/Beirut')->toDateString())->count())->toBe(0);

    $demo = User::where('username', 'demo')->first();
    expect($demo->unreadNotifications()->count())->toBe(3)
        ->and($demo->notifications()->count())->toBeGreaterThan(3);

    $balances = Property::query()->chargeable()->withSum('charges', 'amount_cents')->withSum('payments', 'amount_cents')->get()
        ->map->balanceCents();
    expect($balances->filter(fn ($b) => $b < 0)->count())->toBe(1)
        ->and($balances->filter(fn ($b) => $b === 0)->count())->toBeGreaterThan(3)
        ->and($balances->filter(fn ($b) => $b > 0)->count())->toBeGreaterThan(8);

    // Contracts: Demo Client's yearly contract is due soon, with its first yearly fee charged to the villa.
    $contract = $demo->contract;
    expect(Contract::count())->toBe(3)
        ->and($contract->isDue())->toBeTrue()
        ->and($contract->feeExpenses()->count())->toBe(1)
        ->and($contract->feeProperty->owner_id)->toBe($demo->id);

    // Building contacts: a concierge (who logs in to /building) Demo Client appointed by the company, and an owners' union responsible.
    $sahat = Property::firstWhere('name', 'Sahat Residence');
    expect($sahat->concierge->role)->toBe(Role::Concierge)
        ->and($sahat->representative_id)->toBe($demo->id)
        ->and($sahat->union_sees_accounts)->toBeTrue()
        ->and($sahat->unionResponsible->responsibleBuildings()->orderBy('name')->pluck('union_sees_accounts', 'name')->all())
        ->toBe(['Cedars Building' => false, 'Sahat Residence' => true]);

    // Demo accounts are active with DEMO_PASSWORD / ADMIN_PASSWORD: no setup link, no forced change.
    expect(User::where('password_set_at', null)->count())->toBe(0);
    $this->post(route('login.store'), ['login' => 'georges.haddad', 'password' => 'demo-pass'])->assertRedirect('/my');
    $this->get('/my')->assertOk();
    auth()->logout();
    $this->post(route('login.store'), ['login' => 'concierge', 'password' => 'demo-pass'])->assertRedirect('/building');
    $this->get('/building')->assertOk()->assertSee('Sahat Residence');
    auth()->logout();
    $this->post(route('login.store'), ['login' => 'responsible', 'password' => 'demo-pass'])->assertRedirect('/building');
    $this->get('/building')->assertOk()->assertSee('Sahat Residence')->assertSee('Cedars Building');
    auth()->logout();
    $this->post(route('login.store'), ['login' => 'boss', 'password' => 'secret-pass'])->assertRedirect('/admin');
});
