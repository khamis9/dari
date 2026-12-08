<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for foreign keys and filtered columns that had none. MySQL already indexes every foreign
 * key on its own, SQLite does not: each index is only added where no index on that column exists yet.
 */
return new class extends Migration
{
    /** table => columns, each one index. */
    private const INDEXES = [
        'charges' => [['apartment_id']],          // an apartment's history and balance
        'apartments' => [['owner_id']],           // an owner's apartments
        'payments' => [['payment_date']],         // "Collected this month" across all apartments
        'notifications' => [['notifiable_type', 'notifiable_id', 'read_at']], // the bell's unread count
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                if (! Schema::hasIndex($table, $columns)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $this->name($table, $columns)));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                if (Schema::hasIndex($table, $this->name($table, $columns))) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($this->name($table, $columns)));
                }
            }
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function name(string $table, array $columns): string
    {
        return $table.'_'.implode('_', $columns).'_idx';
    }
};
