<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Receipt vouchers (سند قبض): every payment gets a number "year/sequence" (2026/3). The sequence restarts each
 * year and is never reused: the last number given out per year is kept in receipt_sequences, so deleting
 * a payment does not free its number. Also kept on each payment: the admin who collected it (shown in the
 * app, never on the PDF), whom it was received from (the client's name at the time), and what it is for.
 *
 * Existing payments are numbered in the order they were recorded, by the year they were recorded in
 * (Beirut time). Who collected them is not known: it stays empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedSmallInteger('receipt_year')->nullable()->after('property_id');
            $table->unsignedInteger('receipt_number')->nullable()->after('receipt_year');
            $table->foreignId('collected_by_id')->nullable()->after('method')->constrained('users')->nullOnDelete();
            $table->string('received_from')->nullable()->after('collected_by_id');
            $table->string('description')->nullable()->after('received_from');
            $table->date('period_from')->nullable()->after('description');
            $table->date('period_to')->nullable()->after('period_from');

            $table->unique(['receipt_year', 'receipt_number']);
        });

        $last = [];

        DB::table('payments')->orderBy('created_at')->orderBy('id')->chunk(200, function ($payments) use (&$last): void {
            foreach ($payments as $payment) {
                $year = (int) Carbon::parse($payment->created_at ?? $payment->payment_date, 'UTC')->setTimezone('Asia/Beirut')->year;
                $last[$year] = ($last[$year] ?? 0) + 1;

                $owner = DB::table('properties')->join('users', 'users.id', '=', 'properties.owner_id')
                    ->where('properties.id', $payment->property_id)->value('users.name');

                DB::table('payments')->where('id', $payment->id)->update([
                    'receipt_year' => $year,
                    'receipt_number' => $last[$year],
                    'received_from' => $owner,
                ]);
            }
        });

        $now = now();
        foreach ($last as $year => $number) {
            DB::table('receipt_sequences')->insert(['year' => $year, 'last_number' => $number, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['collected_by_id']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['receipt_year', 'receipt_number']);
            $table->dropColumn(['receipt_year', 'receipt_number', 'collected_by_id', 'received_from', 'description', 'period_from', 'period_to']);
        });

        Schema::dropIfExists('receipt_sequences');
    }
};
