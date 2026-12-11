<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything starts from a client and their property: buildings and apartments become one
 * `properties` table. A building is a property of type "building"; its apartments are units
 * (building_id set). Every apartment keeps its id, so charges, payments, notification links and
 * push links on phones still point at the same unit; only buildings get new ids, and the
 * expenses and announcements of each building follow it. No amount, date or snapshot changes.
 *
 * Schema builder and portable queries only: the same on SQLite (local, tests) and MySQL (production).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12)->index(); // building, apartment, chalet, villa, commercial
            // Set: a unit inside this building. Null: a building, or a standalone property.
            $table->foreignId('building_id')->nullable()->constrained('properties')->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // the client
            $table->string('name'); // building name, unit number ("3B") or standalone label
            $table->string('region', 20)->nullable(); // district (App\Enums\Region); units: their building's
            $table->string('location')->nullable(); // exact location
            $table->string('cadastral_plot', 30)->nullable(); // عقار
            $table->string('cadastral_section', 30)->nullable(); // القسم
            $table->string('cadastral_block', 30)->nullable(); // بلوك
            $table->smallInteger('floor')->nullable(); // 0 = ground, negative = basement
            $table->decimal('area', 8, 2)->nullable(); // m2; required for units (the split by area)
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            // Building contacts (buildings only), both optional.
            $table->foreignId('concierge_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('representative_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['building_id', 'name']);
            $table->index('owner_id', 'properties_owner_id_idx');
        });

        // 1. Apartments, with the same ids. Which building each was in, kept here for step 3.
        $buildingOf = [];

        DB::table('apartments')->orderBy('id')->chunk(200, function ($apartments) use (&$buildingOf): void {
            DB::table('properties')->insert($apartments->map(function (object $apartment) use (&$buildingOf): array {
                $buildingOf[$apartment->id] = $apartment->building_id;

                return [
                    'id' => $apartment->id,
                    'type' => 'apartment',
                    'building_id' => null,
                    'owner_id' => $apartment->owner_id,
                    'name' => $apartment->number,
                    'floor' => $apartment->floor,
                    'area' => $apartment->area,
                    'created_at' => $apartment->created_at,
                    'updated_at' => $apartment->updated_at,
                ];
            })->all());
        });

        // 2. Buildings, after the apartments (new ids, above every apartment id).
        $newId = [];

        foreach (DB::table('buildings')->orderBy('id')->get() as $building) {
            $newId[$building->id] = DB::table('properties')->insertGetId([
                'type' => 'building',
                'name' => $building->name,
                'location' => $building->address,
                'photo_path' => $building->photo_path,
                'notes' => $building->notes,
                'created_at' => $building->created_at,
                'updated_at' => $building->updated_at,
            ]);
        }

        // 3. Each apartment back in its building.
        foreach ($buildingOf as $apartmentId => $oldBuildingId) {
            DB::table('properties')->where('id', $apartmentId)->update(['building_id' => $newId[$oldBuildingId]]);
        }

        // 4. Charges and payments: the same unit ids, now in property_id.
        $this->moveColumn('charges', 'apartment_id', 'property_id');
        $this->moveColumn('payments', 'apartment_id', 'property_id');

        // 5. Expenses and announcements: their building's new id.
        $this->repointToBuilding('expenses', 'expense_date', $newId, nullable: false);
        $this->repointToBuilding('announcements', 'announcement_date', $newId, nullable: true);

        // 6. Personal announcements: for one client.
        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('property_id')->constrained('users')->cascadeOnDelete();
        });
        DB::table('announcements')->whereNotNull('owner_id')->update(['client_id' => DB::raw('owner_id')]);
        Schema::table('announcements', function (Blueprint $table) {
            $table->index(['client_id', 'announcement_date']);
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['owner_id', 'announcement_date']);
            $table->dropColumn('owner_id');
        });

        Schema::drop('apartments');
        Schema::drop('buildings');

        // 7. Owners are clients, also for accounts created without a role.
        DB::table('users')->where('role', 'owner')->update(['role' => 'client']);
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('client')->change();
        });

        // 8. Saved notifications open the same unit at its new address.
        $this->rewriteNotifications('/my/apartments/', '/my/properties/', 'apartment_id', 'property_id');
    }

    public function down(): void
    {
        if (DB::table('properties')->whereNull('building_id')->where('type', '!=', 'building')->exists()
            || DB::table('properties')->whereNotNull('building_id')->whereNull('area')->exists()) {
            throw new RuntimeException('Standalone properties, or units without an area, have no place in the old tables.');
        }

        if (DB::table('users')->where('role', 'concierge')->exists()) {
            throw new RuntimeException('Concierge accounts have no place in the old app: delete them first.');
        }

        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('apartments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('number');
            $table->smallInteger('floor')->nullable();
            $table->decimal('area', 8, 2);
            $table->timestamps();

            $table->unique(['building_id', 'number']);
            $table->index('owner_id', 'apartments_owner_id_idx');
        });

        // Buildings keep their property id; units keep theirs.
        foreach (DB::table('properties')->where('type', 'building')->orderBy('id')->get() as $building) {
            DB::table('buildings')->insert([
                'id' => $building->id,
                'name' => $building->name,
                'address' => $building->location,
                'photo_path' => $building->photo_path,
                'notes' => $building->notes,
                'created_at' => $building->created_at,
                'updated_at' => $building->updated_at,
            ]);
        }

        DB::table('properties')->whereNotNull('building_id')->orderBy('id')->chunk(200, function ($units): void {
            DB::table('apartments')->insert($units->map(fn (object $unit): array => [
                'id' => $unit->id,
                'building_id' => $unit->building_id,
                'owner_id' => $unit->owner_id,
                'number' => $unit->name,
                'floor' => $unit->floor,
                'area' => $unit->area,
                'created_at' => $unit->created_at,
                'updated_at' => $unit->updated_at,
            ])->all());
        });

        DB::table('users')->where('role', 'client')->update(['role' => 'owner']);
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('owner')->change();
        });
        $this->rewriteNotifications('/my/properties/', '/my/apartments/', 'property_id', 'apartment_id');

        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('property_id')->constrained('users')->cascadeOnDelete();
        });
        DB::table('announcements')->whereNotNull('client_id')->update(['owner_id' => DB::raw('client_id')]);
        Schema::table('announcements', function (Blueprint $table) {
            $table->index(['owner_id', 'announcement_date']);
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['client_id', 'announcement_date']);
            $table->dropColumn('client_id');
        });

        $this->repointFromProperty('expenses', 'expense_date', nullable: false);
        $this->repointFromProperty('announcements', 'announcement_date', nullable: true);

        $this->moveColumn('payments', 'property_id', 'apartment_id', references: 'apartments');
        $this->moveColumn('charges', 'property_id', 'apartment_id', references: 'apartments');

        Schema::drop('properties');
    }

    /**
     * Copy a unit column ($from) to $to with a foreign key to $references, then drop $from.
     * charges: unique (expense_id, unit). payments: index (unit, payment_date). New indexes are added
     * before old ones go: MySQL may be using an old one for another foreign key (charges.expense_id).
     */
    private function moveColumn(string $table, string $from, string $to, string $references = 'properties'): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($from, $to) {
            $blueprint->unsignedBigInteger($to)->nullable()->after($from);
        });

        DB::table($table)->update([$to => DB::raw($from)]);

        Schema::table($table, function (Blueprint $blueprint) use ($table, $to, $references) {
            $blueprint->unsignedBigInteger($to)->nullable(false)->change();
            $blueprint->foreign($to)->references('id')->on($references)->restrictOnDelete();

            if ($table === 'charges') {
                $blueprint->unique(['expense_id', $to]);
                $blueprint->index($to, "charges_{$to}_idx");
            } else {
                $blueprint->index([$to, 'payment_date']);
            }
        });

        Schema::table($table, function (Blueprint $blueprint) use ($from) {
            $blueprint->dropForeign([$from]);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($table, $from) {
            if ($table === 'charges') {
                $blueprint->dropUnique(['expense_id', $from]);

                // Added by add_missing_indexes where the database had none (SQLite).
                if (Schema::hasIndex('charges', "charges_{$from}_idx")) {
                    $blueprint->dropIndex("charges_{$from}_idx");
                }
            } else {
                $blueprint->dropIndex([$from, 'payment_date']);
            }
        });

        Schema::table($table, function (Blueprint $blueprint) use ($from) {
            $blueprint->dropColumn($from);
        });
    }

    /**
     * building_id (old building) -> property_id (the building's property id).
     *
     * @param  array<int, int>  $newId  old building id => property id
     */
    private function repointToBuilding(string $table, string $dateColumn, array $newId, bool $nullable): void
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->unsignedBigInteger('property_id')->nullable()->after('id');
        });

        foreach ($newId as $old => $new) {
            DB::table($table)->where('building_id', $old)->update(['property_id' => $new]);
        }

        Schema::table($table, function (Blueprint $blueprint) use ($nullable, $dateColumn) {
            if (! $nullable) {
                $blueprint->unsignedBigInteger('property_id')->nullable(false)->change();
            }

            $blueprint->foreign('property_id')->references('id')->on('properties')->cascadeOnDelete();
            $blueprint->index(['property_id', $dateColumn]);
        });

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->dropForeign(['building_id']);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($dateColumn) {
            $blueprint->dropIndex(['building_id', $dateColumn]);
            $blueprint->dropColumn('building_id');
        });
    }

    /** property_id -> building_id (the building keeps its property id in the old table). */
    private function repointFromProperty(string $table, string $dateColumn, bool $nullable): void
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->unsignedBigInteger('building_id')->nullable()->after('id');
        });

        DB::table($table)->update(['building_id' => DB::raw('property_id')]);

        Schema::table($table, function (Blueprint $blueprint) use ($nullable, $dateColumn) {
            if (! $nullable) {
                $blueprint->unsignedBigInteger('building_id')->nullable(false)->change();
            }

            $blueprint->foreign('building_id')->references('id')->on('buildings')->cascadeOnDelete();
            $blueprint->index(['building_id', $dateColumn]);
        });

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->dropForeign(['property_id']);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($dateColumn) {
            $blueprint->dropIndex(['property_id', $dateColumn]);
            $blueprint->dropColumn('property_id');
        });
    }

    private function rewriteNotifications(string $fromPath, string $toPath, string $fromKey, string $toKey): void
    {
        DB::table('notifications')->orderBy('id')->each(function (object $row) use ($fromPath, $toPath, $fromKey, $toKey): void {
            $data = json_decode($row->data, true);

            if (! is_array($data)) {
                return;
            }

            $changed = false;

            if (is_string($data['url'] ?? null) && str_starts_with($data['url'], $fromPath)) {
                $data['url'] = $toPath.substr($data['url'], strlen($fromPath));
                $changed = true;
            }

            if (array_key_exists($fromKey, $data)) {
                $data[$toKey] = $data[$fromKey];
                unset($data[$fromKey]);
                $changed = true;
            }

            if ($changed) {
                DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
            }
        });
    }
};
