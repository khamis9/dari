<?php

use App\Enums\MaintenanceStatus;
use App\Enums\PettyCashStatus;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RentInstallment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
| Local demo for the user guides: `php artisan demo:showcase`. Tests run inside a transaction, so they skip the wipe.
*/

beforeEach(function () {
    config([
        'building.demo.password' => 'demo-pass',
        'building.demo.owner_phone' => '70 111 222',
        'building.admin' => ['name' => 'Env Admin', 'username' => 'manager', 'phone' => '71 333 444', 'password' => 'admin-pass'],
    ]);
    Storage::fake('public');
    Storage::fake('local');
});

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

/** A folder with three real (1x1) images, the way storage/app/demo-photos would hold photos. */
function showcasePhotos(int $count = 3): string
{
    $folder = sys_get_temp_dir().'/showcase-photos-'.uniqid();
    File::ensureDirectoryExists($folder);

    for ($i = 1; $i <= $count; $i++) {
        file_put_contents("{$folder}/photo{$i}.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    return $folder;
}

it('refuses to run in production, even with --force', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:showcase', ['--force' => true, '--no-wipe' => true])
        ->expectsOutputToContain('Refusing to run')
        ->assertFailed();

    expect(User::count())->toBe(0)->and(Property::count())->toBe(0);
});

it('needs a demo password', function () {
    config(['building.demo.password' => null]);

    $this->artisan('demo:showcase', ['--force' => true, '--no-wipe' => true])
        ->expectsOutputToContain('DEMO_PASSWORD')
        ->assertFailed();
});

it('needs the main admin and a different number for the client, before it wipes anything', function (array $config, string $message) {
    User::factory()->create();
    config($config);

    $this->artisan('demo:showcase', ['--force' => true, '--no-wipe' => true])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(User::count())->toBe(1);
})->with([
    'no admin password' => [['building.admin.password' => null], 'ADMIN_PASSWORD'],
    'one number for both' => [['building.demo.owner_phone' => '+961 71 333 444'], 'same number'],
]);

it('changes nothing when the confirmation is declined', function () {
    $this->artisan('demo:showcase', ['--no-wipe' => true])
        ->expectsConfirmation('Wipe this database and rebuild it with demo data?', 'no')
        ->assertSuccessful();

    expect(User::count())->toBe(0);
});

it('fills every table with realistic data', function () {
    $folder = showcasePhotos();

    $this->artisan('demo:showcase', ['--force' => true, '--no-wipe' => true, '--photos' => $folder])
        ->expectsOutputToContain('Demo data ready')
        ->expectsOutputToContain('(ADMIN_PASSWORD)')
        ->expectsOutputToContain('(DEMO_OWNER_PHONE)')
        ->expectsOutputToContain('Client, building responsible appointed by the company')
        ->expectsOutputToContain('Building responsible, owners\' union')
        ->expectsOutputToContain('salim.barakat')
        ->assertSuccessful();

    // Every table of the app has rows (the framework's own housekeeping tables and web push subscriptions, which
    // need a real phone, are left out).
    $skipped = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'sessions', 'push_subscriptions', 'sqlite_sequence'];
    $tables = collect(Schema::getTables())->pluck('name')->reject(fn (string $name): bool => in_array($name, $skipped, true));
    expect($tables)->not->toBeEmpty();
    foreach ($tables as $table) {
        expect(DB::table($table)->count())->toBeGreaterThan(0, "Table {$table} is empty");
    }

    // The main admin is the one in .env, with its own password; the others use the demo password.
    $main = User::where('username', 'manager')->sole();
    expect($main->role)->toBe(Role::Admin)
        ->and([$main->name, $main->phone])->toBe(['Env Admin', '71333444'])
        ->and(Hash::check('admin-pass', $main->password))->toBeTrue()
        ->and(Payment::where('collected_by_id', $main->id)->count())->toBeGreaterThan(10);

    // DEMO_OWNER_PHONE belongs to one client, who owes money.
    $owner = User::where('phone', '70111222')->sole();
    expect($owner->role)->toBe(Role::Client)
        ->and($owner->properties->sum(fn (Property $p): int => $p->balanceCents()))->toBeGreaterThan(0);

    // The people: 3 admins, about 40 clients in two languages, tenants and concierges.
    expect(User::where('role', Role::Admin)->count())->toBe(3)
        ->and(User::where('role', Role::Client)->count())->toBe(40)
        ->and(User::where('role', Role::Client)->where('locale', 'ar')->count())->toBeGreaterThan(10)
        ->and(User::where('role', Role::Client)->where('locale', 'en')->count())->toBeGreaterThan(10)
        ->and(User::where('role', Role::Tenant)->count())->toBe(6)
        ->and(User::where('role', Role::Concierge)->count())->toBe(2)
        ->and(User::whereNull('password_set_at')->count())->toBe(0)
        ->and(User::whereKeyNot([$main->id, $owner->id])->pluck('phone')->every(fn (string $phone): bool => preg_match('/^03000\d{3}$/', $phone) === 1))->toBeTrue();
    foreach (User::whereKeyNot($main->id)->get() as $user) {
        expect(Hash::check('demo-pass', $user->password))->toBeTrue();
    }

    // The properties, each with a region, a location, cadastral numbers and a photo.
    expect(Property::where('type', PropertyType::Building)->count())->toBe(4)
        ->and(Property::where('type', PropertyType::Villa)->count())->toBe(2)
        ->and(Property::where('type', PropertyType::Chalet)->count())->toBe(1)
        ->and(Property::where('type', PropertyType::Commercial)->count())->toBe(2)
        ->and(Property::where('type', PropertyType::Building)->distinct()->count('region'))->toBe(4);
    foreach (Property::whereNull('building_id')->get() as $property) {
        expect($property->region)->not->toBeNull()
            ->and($property->location)->not->toBeEmpty()
            ->and($property->cadastral_plot)->not->toBeEmpty()
            ->and($property->photo_path)->not->toBeNull();
        Storage::disk('public')->assertExists($property->photo_path);
    }
    expect(Property::whereNotNull('concierge_id')->count())->toBe(2)
        ->and(Property::whereNotNull('representative_id')->count())->toBe(2);

    // The owners' union responsible: not a client, two buildings, the accounts of one of them, and a request that moved forward.
    $responsible = User::where('role', Role::UnionResponsible)->sole();
    expect($responsible->responsibleBuildings()->orderBy('name')->pluck('union_sees_accounts', 'name')->all())->toBe(['Cedars Building' => false, 'Sahat Residence' => true])
        ->and(DB::table('maintenance_requests')->where('requester_id', $responsible->id)->where('status', '!=', 'submitted')->count())->toBe(1);

    // Money: every expense is split to the cent, expenses span 12 months, every payment has a receipt number.
    foreach (Expense::with('charges')->get() as $expense) {
        expect($expense->charges->sum('amount_cents'))->toBe($expense->amount_cents);
    }
    $months = Expense::query()->pluck('expense_date')->map(fn ($date) => $date->format('Y-m'))->unique();
    expect($months->count())->toBeGreaterThanOrEqual(12)
        ->and(Expense::where('split_mode', 'manual')->count())->toBeGreaterThan(5)
        ->and(Expense::where('split_mode', 'area')->count())->toBeGreaterThan(50)
        ->and(Payment::whereNull('receipt_number')->count())->toBe(0)
        ->and(Payment::whereDate('payment_date', '>', now('Asia/Beirut')->toDateString())->count())->toBe(0);

    $balances = Property::query()->chargeable()->withSum('charges', 'amount_cents')->withSum('payments', 'amount_cents')->get()->map->balanceCents();
    expect($balances->filter(fn (int $b): bool => $b === 0)->count())->toBeGreaterThan(10)
        ->and($balances->filter(fn (int $b): bool => $b > 0)->count())->toBeGreaterThan(10)
        ->and($balances->filter(fn (int $b): bool => $b > 100000)->count())->toBeGreaterThanOrEqual(2);

    // Contracts: yearly with fees, one-time, and some renewing within 30 days.
    expect(DB::table('contracts')->where('type', 'one_time')->count())->toBeGreaterThan(5)
        ->and(DB::table('contracts')->where('type', 'yearly')->whereNotNull('yearly_fee_cents')->count())->toBeGreaterThan(5)
        ->and(Contract::due()->count())->toBeGreaterThanOrEqual(3);

    // Six leases: every frequency, rent changes in year 2, partial and overdue installments, one renewing soon.
    $leases = Lease::with('rents', 'installments')->get();
    expect($leases)->toHaveCount(6)
        ->and($leases->pluck('frequency_months')->unique()->sort()->values()->all())->toBe([1, 3, 6, 12])
        ->and($leases->filter(fn (Lease $l): bool => count($l->rents) > 1 && $l->rents->firstWhere('year_number', 2)->rent_cents > $l->rents->firstWhere('year_number', 1)->rent_cents)->count())->toBeGreaterThanOrEqual(3)
        ->and($leases->filter->renewalIsDue()->count())->toBe(1)
        ->and(RentInstallment::query()->overdue()->count())->toBeGreaterThan(2)
        ->and(DB::table('rent_payments')->count())->toBeGreaterThan(10);

    // Maintenance: every status, from clients, tenants, a concierge and both responsibles, with before/after photos.
    foreach (MaintenanceStatus::cases() as $status) {
        expect(DB::table('maintenance_requests')->where('status', $status->value)->count())->toBeGreaterThan(0, "No request is {$status->value}");
    }
    $requesters = DB::table('maintenance_requests')->join('users', 'users.id', '=', 'requester_id')->pluck('users.role')->unique();
    expect($requesters)->toContain('client', 'tenant', 'concierge')
        ->and(DB::table('maintenance_requests')->join('properties', 'properties.id', '=', 'property_id')->join('users', 'users.id', '=', 'requester_id')
            ->whereColumn('properties.representative_id', 'users.id')->count())->toBeGreaterThan(0)
        ->and(DB::table('maintenance_photos')->where('kind', 'before')->count())->toBeGreaterThan(0)
        ->and(DB::table('maintenance_photos')->where('kind', 'after')->count())->toBeGreaterThan(0)
        ->and(DB::table('maintenance_requests')->whereIn('status', ['completed', 'closed'])
            ->whereNotIn('id', DB::table('maintenance_photos')->where('kind', 'after')->select('maintenance_request_id'))->count())->toBe(0);

    // Announcements for buildings and for one client, some with photos (never more than 6).
    expect(DB::table('announcements')->whereNotNull('property_id')->count())->toBeGreaterThan(10)
        ->and(DB::table('announcements')->whereNotNull('client_id')->count())->toBeGreaterThan(3)
        ->and(DB::table('announcement_photos')->select('announcement_id')->groupBy('announcement_id')->havingRaw('count(*) > 6')->get())->toBeEmpty();

    // Services of every type, with past items and documents; petty cash at every stage.
    expect(DB::table('services')->count())->toBeGreaterThan(15)
        ->and(DB::table('service_items')->whereNotNull('done_on')->count())->toBeGreaterThan(20)
        ->and(DB::table('attachments')->where('attachable_type', (new Service)->getMorphClass())->count())->toBeGreaterThan(0);
    foreach (PettyCashStatus::cases() as $status) {
        expect(DB::table('petty_cash_entries')->where('kind', 'spent')->where('status', $status->value)->count())->toBeGreaterThan(0, "No spending is {$status->value}");
    }
    expect(DB::table('petty_cash_entries')->where('kind', 'given')->count())->toBeGreaterThan(2);

    // Notifications for every role.
    foreach (['admin', 'client', 'tenant', 'concierge', 'union_responsible'] as $role) {
        expect(DB::table('notifications')->join('users', 'users.id', '=', 'notifiable_id')->where('users.role', $role)->count())->toBeGreaterThan(0, "No notification for a {$role}");
    }

    // Logins really work: each role lands on its own home.
    $this->post(route('login.store'), ['login' => 'manager', 'password' => 'admin-pass'])->assertRedirect('/admin');
    auth()->logout();
    foreach (['maya.saab' => '/admin', 'nadine.khoury' => '/my', 'lina.sabbagh' => '/rent', 'hassan.mrad' => '/building', 'salim.barakat' => '/building'] as $username => $home) {
        $this->post(route('login.store'), ['login' => $username, 'password' => 'demo-pass'])->assertRedirect($home);
        $this->get($home)->assertOk();
        auth()->logout();
    }

    File::deleteDirectory($folder);
});

it('skips every photo when the photo folder has no images', function () {
    $folder = sys_get_temp_dir().'/showcase-empty-'.uniqid();
    File::ensureDirectoryExists($folder);

    $this->artisan('demo:showcase', ['--force' => true, '--no-wipe' => true, '--photos' => $folder])
        ->expectsOutputToContain('photos are skipped')
        ->assertSuccessful();

    expect(Property::whereNotNull('photo_path')->count())->toBe(0)
        ->and(DB::table('announcement_photos')->count())->toBe(0)
        ->and(DB::table('maintenance_photos')->count())->toBe(0)
        ->and(Property::count())->toBeGreaterThan(40);

    File::deleteDirectory($folder);
});
