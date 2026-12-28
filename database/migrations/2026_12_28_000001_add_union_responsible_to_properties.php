<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Buildings only: the building responsible of the owners' union, and whether the admin lets them see its accounts.
            $table->foreignId('union_responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('union_sees_accounts')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('union_responsible_id');
            $table->dropColumn('union_sees_accounts');
        });
    }
};
