<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rentals: properties the company rents out for their clients. A lease (tenant, dates, payment frequency,
 * rent per lease year), its rent installments, and the rent payments made against them. A renewal is a
 * new lease that points at the one before it, so the history is kept. Money in USD integer cents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->restrictOnDelete();
            // The lease this one renews.
            $table->foreignId('previous_lease_id')->nullable()->constrained('leases')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('signed_on')->nullable();
            $table->date('renews_on');
            $table->unsignedTinyInteger('frequency_months'); // 1, 3, 6 or 12
            $table->text('notes')->nullable();
            // The renewal date the tenant was last reminded of, 60 and 30 days before: one reminder each.
            $table->date('renewal_60_notified_for')->nullable();
            $table->date('renewal_30_notified_for')->nullable();
            $table->timestamps();

            $table->index('renews_on');
            $table->index(['property_id', 'starts_on']);
        });

        Schema::create('lease_rents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year_number'); // 1 = the lease's first year
            $table->unsignedBigInteger('rent_cents'); // the whole year's rent
            $table->timestamps();

            $table->unique(['lease_id', 'year_number']);
        });

        Schema::create('rent_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('period_from');
            $table->date('period_to');
            $table->date('due_on');
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('due_soon_notified_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['lease_id', 'sequence']);
            $table->index('due_on');
        });

        Schema::create('rent_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->foreignId('rent_installment_id')->constrained()->restrictOnDelete();
            // Same voucher book as payments: the number comes from receipt_sequences.
            $table->unsignedSmallInteger('receipt_year');
            $table->unsignedInteger('receipt_number');
            $table->unsignedBigInteger('amount_cents');
            $table->date('payment_date');
            $table->string('method', 20)->default('cash');
            $table->foreignId('collected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('received_from')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['receipt_year', 'receipt_number']);
            $table->index('payment_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_payments');
        Schema::dropIfExists('rent_installments');
        Schema::dropIfExists('lease_rents');
        Schema::dropIfExists('leases');
    }
};
