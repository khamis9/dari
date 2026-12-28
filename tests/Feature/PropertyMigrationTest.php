<?php

use App\Notifications\NewExpense;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| The move from buildings + apartments to properties keeps every row: on a separate SQLite file the
| app's schema is built as it was before (every migration up to 2026_12_11), filled with old data,
| then migrated forward, checked, and rolled back.
*/

const NEW_MIGRATIONS = ['2026_12_12_000001_move_buildings_and_apartments_into_properties.php', '2026_12_12_000002_create_contracts_table.php', '2026_12_27_000001_add_area_neighborhood_and_sale_to_properties.php', '2026_12_27_000002_create_options_table.php', '2026_12_28_000001_add_union_responsible_to_properties.php'];

beforeEach(function () {
    $this->file = tempnam(sys_get_temp_dir(), 'legacy');
    config(['database.connections.legacy' => [
        'driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => true,
    ]]);
    // The push subscriptions migration names its own connection.
    config(['webpush.database_connection' => 'legacy']);

    $old = collect(glob(database_path('migrations/*.php')))
        ->reject(fn (string $path) => in_array(basename($path), NEW_MIGRATIONS, true))
        ->values()->all();
    Artisan::call('migrate', ['--database' => 'legacy', '--path' => $old, '--realpath' => true, '--force' => true]);

    $this->db = DB::connection('legacy');
    seedLegacyData($this->db);
});

afterEach(function () {
    DB::purge('legacy');
    @unlink($this->file);
});

function migrateLegacy(): void
{
    Artisan::call('migrate', ['--database' => 'legacy', '--force' => true]);
}

/** The old schema's data: two buildings, four apartments (ids unlike the buildings'), both kinds of expense. */
function seedLegacyData(Connection $db): void
{
    $at = '2026-12-01 10:00:00';
    $db->table('users')->insert([
        ['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'username' => 'admin', 'phone' => '03000001', 'password' => 'x', 'created_at' => $at, 'updated_at' => $at],
        ['id' => 2, 'name' => 'Nadine', 'role' => 'owner', 'username' => 'nadine', 'phone' => '03000002', 'password' => 'x', 'created_at' => $at, 'updated_at' => $at],
        ['id' => 3, 'name' => 'Karim', 'role' => 'owner', 'username' => 'karim', 'phone' => '03000003', 'password' => 'x', 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('buildings')->insert([
        ['id' => 1, 'name' => 'Cedar Tower', 'address' => 'Hamra, Beirut', 'photo_path' => 'buildings/cedar.jpg', 'notes' => 'Generator on roof', 'created_at' => $at, 'updated_at' => $at],
        ['id' => 2, 'name' => 'Olive Court', 'address' => null, 'photo_path' => null, 'notes' => null, 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('apartments')->insert([
        ['id' => 3, 'building_id' => 1, 'owner_id' => 2, 'number' => '1A', 'floor' => 1, 'area' => 100, 'created_at' => $at, 'updated_at' => $at],
        ['id' => 4, 'building_id' => 1, 'owner_id' => 3, 'number' => '2A', 'floor' => 2, 'area' => 150.5, 'created_at' => $at, 'updated_at' => $at],
        ['id' => 7, 'building_id' => 2, 'owner_id' => 2, 'number' => '1A', 'floor' => 0, 'area' => 80, 'created_at' => $at, 'updated_at' => $at],
        ['id' => 9, 'building_id' => 2, 'owner_id' => null, 'number' => 'Shop', 'floor' => -1, 'area' => 120, 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('expenses')->insert([
        ['id' => 1, 'building_id' => 1, 'title' => 'Diesel', 'amount_cents' => 10000, 'split_mode' => 'area', 'total_area' => 250.5, 'expense_date' => '2026-11-05', 'notes' => null, 'created_at' => $at, 'updated_at' => $at],
        ['id' => 2, 'building_id' => 2, 'title' => 'Door', 'amount_cents' => 7000, 'split_mode' => 'manual', 'total_area' => null, 'expense_date' => '2026-11-20', 'notes' => 'New lock', 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('charges')->insert([
        ['expense_id' => 1, 'apartment_id' => 3, 'amount_cents' => 3992, 'area' => 100, 'created_at' => $at, 'updated_at' => $at],
        ['expense_id' => 1, 'apartment_id' => 4, 'amount_cents' => 6008, 'area' => 150.5, 'created_at' => $at, 'updated_at' => $at],
        ['expense_id' => 2, 'apartment_id' => 7, 'amount_cents' => 2000, 'area' => 80, 'created_at' => $at, 'updated_at' => $at],
        ['expense_id' => 2, 'apartment_id' => 9, 'amount_cents' => 5000, 'area' => 120, 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('payments')->insert([
        ['apartment_id' => 3, 'amount_cents' => 2500, 'payment_date' => '2026-11-10', 'method' => 'cash', 'notes' => 'Paid to the manager', 'created_at' => $at, 'updated_at' => $at],
        ['apartment_id' => 7, 'amount_cents' => 3000, 'payment_date' => '2026-11-25', 'method' => 'cash', 'notes' => null, 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('announcements')->insert([
        ['id' => 1, 'building_id' => 1, 'owner_id' => null, 'title' => 'Water cut', 'body' => 'Thursday', 'announcement_date' => '2026-11-30', 'created_at' => $at, 'updated_at' => $at],
        ['id' => 2, 'building_id' => null, 'owner_id' => 2, 'title' => 'Your balcony', 'body' => 'Fixed', 'announcement_date' => '2026-12-01', 'created_at' => $at, 'updated_at' => $at],
    ]);
    $db->table('announcement_photos')->insert([
        'announcement_id' => 2, 'kind' => 'before', 'path' => 'announcements/balcony.jpg', 'position' => 0, 'created_at' => $at, 'updated_at' => $at,
    ]);
    $db->table('notifications')->insert([
        'id' => 'n-1', 'type' => NewExpense::class, 'notifiable_type' => 'App\\Models\\User', 'notifiable_id' => 2,
        'data' => json_encode(['kind' => 'expense', 'params' => ['title' => 'Diesel', 'cents' => 3992, 'apartment' => '1A'], 'url' => '/my/apartments/3/expenses/1', 'expense_id' => 1, 'apartment_id' => 3]),
        'created_at' => $at, 'updated_at' => $at,
    ]);
}

/** Every amount, date, snapshot and link that matters, by the old ids. */
function legacySnapshot(Connection $db, string $unitTable, string $unitKey, string $numberColumn, Closure $buildingName): array
{
    return [
        'units' => $db->table($unitTable)->orderBy('id')->get()
            ->map(fn ($u) => [$u->id, $buildingName($u), $u->{$numberColumn}, (int) $u->floor, (string) $u->area, $u->owner_id])->all(),
        'charges' => $db->table('charges')->orderBy('id')->get()
            ->map(fn ($c) => [$c->expense_id, $c->{$unitKey}, $c->amount_cents, (string) $c->area])->all(),
        'payments' => $db->table('payments')->orderBy('id')->get()
            ->map(fn ($p) => [$p->{$unitKey}, $p->amount_cents, $p->payment_date, $p->method, $p->notes])->all(),
        'expenses' => $db->table('expenses')->orderBy('id')->get()
            ->map(fn ($e) => [$e->title, $e->amount_cents, $e->split_mode, (string) $e->total_area, $e->expense_date, $e->notes])->all(),
        'photos' => $db->table('announcement_photos')->pluck('path', 'announcement_id')->all(),
    ];
}

test('buildings, apartments, charges and payments move into properties unchanged', function () {
    $oldBuildingName = fn ($u) => $this->db->table('buildings')->where('id', $u->building_id)->value('name');
    $before = legacySnapshot($this->db, 'apartments', 'apartment_id', 'number', $oldBuildingName);

    migrateLegacy();

    $newBuildingName = fn ($u) => $this->db->table('properties')->where('id', $u->building_id)->value('name');
    $units = fn () => $this->db->table('properties')->whereNotNull('building_id');
    $after = legacySnapshot($this->db, 'properties', 'property_id', 'name', $newBuildingName);
    $after['units'] = $units()->orderBy('id')->get()
        ->map(fn ($u) => [$u->id, $newBuildingName($u), $u->name, (int) $u->floor, (string) $u->area, $u->owner_id])->all();

    expect($after)->toBe($before)
        ->and($units()->pluck('type')->unique()->all())->toBe(['apartment']);

    // Buildings keep their details, under new ids above the apartments'.
    $cedar = $this->db->table('properties')->where('name', 'Cedar Tower')->first();
    expect($cedar)->type->toBe('building')->location->toBe('Hamra, Beirut')->photo_path->toBe('buildings/cedar.jpg')
        ->notes->toBe('Generator on roof')->region->toBeNull()->building_id->toBeNull()
        ->and($cedar->id)->toBeGreaterThan(9)
        ->and($this->db->table('properties')->where('type', 'building')->count())->toBe(2);

    // Expenses and building announcements point at the building; the personal one at its client.
    $olive = $this->db->table('properties')->where('name', 'Olive Court')->value('id');
    expect($this->db->table('expenses')->orderBy('id')->pluck('property_id')->all())->toBe([$cedar->id, $olive])
        ->and($this->db->table('announcements')->orderBy('id')->get(['property_id', 'client_id'])->map(fn ($a) => (array) $a)->all())
        ->toBe([['property_id' => $cedar->id, 'client_id' => null], ['property_id' => null, 'client_id' => 2]]);

    // Every balance is the same: charges − payments per unit.
    $balances = fn (string $key) => collect([3, 4, 7, 9])->mapWithKeys(fn (int $id) => [$id => (int) $this->db->table('charges')->where($key, $id)->sum('amount_cents')
        - (int) $this->db->table('payments')->where($key, $id)->sum('amount_cents')])->all();
    expect($balances('property_id'))->toBe([3 => 1492, 4 => 6008, 7 => -1000, 9 => 5000]);

    // Owners are clients, and new accounts default to client too.
    expect($this->db->table('users')->orderBy('id')->pluck('role')->all())->toBe(['admin', 'client', 'client']);

    // A saved notification opens the same unit at its new address.
    $data = json_decode($this->db->table('notifications')->value('data'), true);
    expect($data['url'])->toBe('/my/properties/3/expenses/1')
        ->and($data['property_id'])->toBe(3)
        ->and($data)->not->toHaveKey('apartment_id');

    // Nothing points at a missing row.
    expect($this->db->select('PRAGMA foreign_key_check'))->toBe([])
        ->and($this->db->getSchemaBuilder()->hasTable('apartments'))->toBeFalse()
        ->and($this->db->getSchemaBuilder()->hasTable('buildings'))->toBeFalse()
        ->and($this->db->getSchemaBuilder()->hasTable('contracts'))->toBeTrue();
});

test('rolling back restores the old tables with the same rows', function () {
    $oldBuildingName = fn ($u) => $this->db->table('buildings')->where('id', $u->building_id)->value('name');
    $before = legacySnapshot($this->db, 'apartments', 'apartment_id', 'number', $oldBuildingName);
    $buildings = $this->db->table('buildings')->orderBy('id')->get(['name', 'address', 'photo_path', 'notes'])->map(fn ($b) => (array) $b)->all();
    $notification = $this->db->table('notifications')->value('data');

    migrateLegacy();
    Artisan::call('migrate:rollback', ['--database' => 'legacy', '--step' => count(NEW_MIGRATIONS), '--force' => true]);

    expect(legacySnapshot($this->db, 'apartments', 'apartment_id', 'number', $oldBuildingName))->toBe($before)
        ->and($this->db->table('buildings')->orderBy('id')->get(['name', 'address', 'photo_path', 'notes'])->map(fn ($b) => (array) $b)->all())->toBe($buildings)
        ->and($this->db->table('users')->orderBy('id')->pluck('role')->all())->toBe(['admin', 'owner', 'owner'])
        ->and(json_decode($this->db->table('notifications')->value('data'), true))->toBe(json_decode($notification, true))
        ->and($this->db->getSchemaBuilder()->hasTable('properties'))->toBeFalse();
});

test('rolling back is refused while a standalone property exists', function () {
    migrateLegacy();
    $this->db->table('properties')->insert(['type' => 'villa', 'name' => 'Villa Faqra', 'owner_id' => 2, 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => Artisan::call('migrate:rollback', ['--database' => 'legacy', '--step' => count(NEW_MIGRATIONS), '--force' => true]))
        ->toThrow(RuntimeException::class);
});
