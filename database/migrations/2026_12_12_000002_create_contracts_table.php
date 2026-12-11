<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A client's contract: yearly (renewal date, optional yearly fee charged to one of their properties)
 * or one-time. One per client; clients from before contracts existed have none until it is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('type', 10); // yearly | one_time
            $table->date('starts_on');
            $table->date('renews_on')->nullable(); // yearly only
            $table->unsignedBigInteger('yearly_fee_cents')->nullable(); // USD, integer cents
            $table->foreignId('fee_property_id')->nullable()->constrained('properties')->nullOnDelete();
            // The renewal date the client was last reminded of: one reminder per renewal.
            $table->date('renewal_notified_for')->nullable();
            $table->timestamps();

            $table->index('renews_on');
        });

        // A yearly fee is charged as an expense on the chosen property, marked with its contract.
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('property_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['contract_id']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('contract_id');
        });

        Schema::dropIfExists('contracts');
    }
};
