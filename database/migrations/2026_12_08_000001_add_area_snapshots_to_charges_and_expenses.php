<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What an expense was split by, kept so an owner can see how their share was calculated
        // even after apartments change. Nullable only for rows nothing could be backfilled for.
        Schema::table('charges', function (Blueprint $table) {
            $table->decimal('area', 8, 2)->nullable()->after('amount_cents'); // the apartment's m2 at the time
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->decimal('total_area', 10, 2)->nullable()->after('amount_cents'); // the building's total m2 at the time
        });

        // Existing rows: use the areas as they are now (the best information there is).
        DB::table('charges')->update([
            'area' => DB::raw('(select area from apartments where apartments.id = charges.apartment_id)'),
        ]);

        DB::table('expenses')->update([
            'total_area' => DB::raw('(select sum(area) from charges where charges.expense_id = expenses.id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('total_area');
        });

        Schema::table('charges', function (Blueprint $table) {
            $table->dropColumn('area');
        });
    }
};
