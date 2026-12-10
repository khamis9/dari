<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How an expense was divided: "area" (by the apartments' areas) or "manual" (typed per apartment).
 * Every existing expense was split by area.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('split_mode', 10)->default('area')->after('amount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('split_mode');
        });
    }
};
