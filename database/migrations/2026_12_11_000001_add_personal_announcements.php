<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An announcement is either for a building (building_id) or personal, for one owner (owner_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->unsignedBigInteger('building_id')->nullable()->change();
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('building_id')->constrained('users')->cascadeOnDelete();
            $table->index(['owner_id', 'announcement_date']);
        });
    }

    public function down(): void
    {
        DB::table('announcements')->whereNull('building_id')->delete();

        // The foreign key first: MySQL will not drop the index it relies on.
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['owner_id', 'announcement_date']);
            $table->dropColumn('owner_id');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->unsignedBigInteger('building_id')->nullable(false)->change();
        });
    }
};
