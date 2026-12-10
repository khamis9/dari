<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Users set their own password: through a one-time setup link, or after logging in with a temporary
 * password (must_change_password). password_set_at is null while the account is only invited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('setup_token', 64)->nullable(); // sha256 of the live setup link's token
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_set_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
        });

        // Accounts that exist already log in with a password: they are active.
        DB::table('users')->update(['password_set_at' => DB::raw('created_at')]);
        DB::table('users')->whereNull('password_set_at')->update(['password_set_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['setup_token', 'must_change_password', 'password_set_at', 'deactivated_at']);
        });
    }
};
