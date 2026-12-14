<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "account setup finished" admin notification was removed: saved ones have no class to render their text.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')->where('type', 'App\Notifications\Admin\AccountReady')->delete();
    }

    public function down(): void {}
};
