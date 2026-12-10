<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A foreign number typed as "00965..." used to be stored with its "00". Foreign numbers are now
     * stored as country code + number, which is also what logging in looks for.
     */
    public function up(): void
    {
        foreach (DB::table('users')->where('phone', 'like', '00%')->get(['id', 'phone']) as $user) {
            if (preg_match('/^00(?!961)([1-9]\d{8,14})$/', $user->phone, $m) !== 1) {
                continue;
            }

            // Phones are unique: if another account already has the number, this one stays as it is.
            if (DB::table('users')->where('phone', $m[1])->doesntExist()) {
                DB::table('users')->where('id', $user->id)->update(['phone' => $m[1]]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: both forms are the same number.
    }
};
