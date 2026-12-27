<?php

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| The lists move from the code to the database and no record changes: on a separate SQLite file the schema is
| built as it was before, filled, migrated forward, compared, and rolled back.
*/

const OPTIONS_MIGRATION = '2026_12_27_000002_create_options_table.php';

beforeEach(function () {
    $this->file = tempnam(sys_get_temp_dir(), 'options');
    config(['database.connections.before' => ['driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => true]]);
    config(['webpush.database_connection' => 'before']);

    $old = collect(glob(database_path('migrations/*.php')))->reject(fn (string $path) => basename($path) === OPTIONS_MIGRATION)->values()->all();
    Artisan::call('migrate', ['--database' => 'before', '--path' => $old, '--realpath' => true, '--force' => true]);

    $this->db = DB::connection('before');
    fillBeforeOptions($this->db);
});

afterEach(function () {
    DB::purge('before');
    @unlink($this->file);
});

/** One record for every value the old lists had, and areas and neighborhoods typed in both languages. */
function fillBeforeOptions(Connection $db): void
{
    $db->table('users')->insert(['id' => 1, 'name' => 'Nadine', 'role' => 'client', 'username' => 'nadine', 'phone' => '03000002', 'password' => 'x']);

    $regions = ['beirut', 'baabda', 'aley', 'chouf', 'metn', 'keserwan', 'jbeil', 'tripoli', 'koura', 'zgharta', 'bsharri', 'batroun', 'minieh_danniyeh', 'akkar', 'baalbek', 'hermel', 'zahle', 'west_beqaa', 'rashaya', 'saida', 'jezzine', 'tyre', 'nabatieh', 'marjeyoun', 'hasbaya', 'bint_jbeil'];
    $typed = [['المزرعة', 'Badaro'], ['Mazraa', 'badaro'], ['المزرعة', null], [null, ''], ['Rmeil 12', 'الحمرا']];
    $types = ['building', 'apartment', 'chalet', 'villa', 'commercial'];
    foreach ($regions as $i => $region) {
        [$area, $neighborhood] = $typed[$i % count($typed)];
        $db->table('properties')->insert([
            'id' => $i + 1, 'type' => $types[$i % count($types)], 'name' => "Property {$i}", 'region' => $region, 'owner_id' => 1,
            'cadastral_area' => $area, 'neighborhood' => $neighborhood, 'cadastral_plot' => "{$i}", 'area' => 100 + $i, 'updated_at' => '2026-12-01 10:00:00',
        ]);
    }

    $subtypes = [
        'maintenance' => ['electrical', 'sanitary', 'fixing', 'other'], 'renovation' => ['outside', 'inside', 'painting', 'tiling', 'other'],
        'follow_up' => ['municipality', 'telephone', 'electricity', 'common_charges', 'generator_fuel', 'other'],
        'caring' => ['cleaning', 'pest_control', 'laundry', 'buying_goods', 'other'],
        'marketing' => ['buying', 'selling', 'renting', 'collecting_rent', 'campaigns', 'other'],
        'legal' => ['inheritance', 'transfer_of_ownership', 'registration', 'other'],
    ];
    foreach ($subtypes as $type => $kinds) {
        foreach ($kinds as $kind) {
            $db->table('services')->insert(['property_id' => 1, 'type' => $type, 'subtype' => "{$type}.{$kind}", 'frequency' => 'monthly', 'status' => 'planned']);
        }
    }
    foreach (['electrical', 'sanitary', 'fixing', 'other'] as $category) {
        $db->table('maintenance_requests')->insert(['property_id' => 2, 'requester_id' => 1, 'category' => $category, 'description' => 'x', 'status' => 'submitted']);
    }
}

/** @return array<string, list<array<string, mixed>>> */
function recordsOf(Connection $db): array
{
    return collect(['properties', 'services', 'maintenance_requests'])
        ->mapWithKeys(fn (string $table) => [$table => $db->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
}

test('every record keeps its value: codes stay, and typed areas and neighborhoods become options named the same', function () {
    $before = recordsOf($this->db);

    Artisan::call('migrate', ['--database' => 'before', '--force' => true]);

    $names = fn (string $list) => $this->db->table('options')->where('list', $list)->get()->mapWithKeys(fn ($o) => [$o->value => $o->name_en ?? $o->name_ar]);
    $areas = $names('cadastral_area');
    $neighborhoods = $names('neighborhood');

    // Read back through the options, every column of every record is what it was.
    $after = recordsOf($this->db);
    $after['properties'] = array_map(fn (array $p) => [
        ...$p,
        'cadastral_area' => $p['cadastral_area'] === null ? null : $areas[$p['cadastral_area']],
        'neighborhood' => in_array($p['neighborhood'], [null, ''], true) ? $p['neighborhood'] : $neighborhoods[$p['neighborhood']],
    ], $after['properties']);
    expect($after)->toBe($before);

    // Texts that differ stay apart, as options; the missing language is left for an admin.
    expect($areas->values()->all())->toEqualCanonicalizing(['المزرعة', 'Mazraa', 'Rmeil 12'])
        ->and($neighborhoods->values()->all())->toEqualCanonicalizing(['Badaro', 'badaro', 'الحمرا'])
        ->and($this->db->table('options')->where('name_ar', 'المزرعة')->value('name_en'))->toBeNull()
        ->and($this->db->table('options')->where('name_en', 'Mazraa')->value('name_ar'))->toBeNull();

    // Each code a record holds has its option, with both names.
    foreach (['region' => ['properties', 'region'], 'service_type' => ['services', 'type'], 'service_subtype' => ['services', 'subtype'], 'maintenance_category' => ['maintenance_requests', 'category']] as $list => [$table, $column]) {
        $values = $this->db->table($table)->distinct()->pluck($column)->all();
        expect($this->db->table('options')->where('list', $list)->whereNotNull('name_en')->whereNotNull('name_ar')->pluck('value')->all())->toEqualCanonicalizing($values);
    }
    expect($this->db->table('options')->where('list', 'property_type')->orderBy('position')->pluck('value')->all())->toBe(['apartment', 'chalet', 'villa', 'commercial']);
});

test('rolling back puts the typed texts back, and is refused while an added option is used', function () {
    $before = recordsOf($this->db);
    Artisan::call('migrate', ['--database' => 'before', '--force' => true]);

    $this->db->table('properties')->where('id', 3)->update(['type' => 'xoffice1']);
    expect(fn () => Artisan::call('migrate:rollback', ['--database' => 'before', '--step' => 1, '--force' => true]))->toThrow(RuntimeException::class);
    $this->db->table('properties')->where('id', 3)->update(['type' => 'chalet']);

    Artisan::call('migrate:rollback', ['--database' => 'before', '--step' => 1, '--force' => true]);
    expect(recordsOf($this->db))->toBe($before)
        ->and($this->db->getSchemaBuilder()->hasTable('options'))->toBeFalse();
});
