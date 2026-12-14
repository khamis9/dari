<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Petty cash: cash given to an admin, and what they spend from it (counted once approved). Attachments: the
 * PDFs and photos kept with a service, a service item, a petty cash spending, a contract or a lease.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('petty_cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('holder_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 10); // given or spent
            $table->unsignedBigInteger('amount_cents'); // USD, integer cents
            $table->date('entry_date');
            $table->string('description')->nullable();
            $table->string('status', 10)->default('pending'); // pending, approved or rejected; cash given is approved
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['holder_id', 'entry_date']);
            $table->index('status');
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('attachable_type', 30);
            $table->unsignedBigInteger('attachable_id');
            $table->string('path');
            $table->string('name'); // as it was called on the admin's device
            $table->string('mime', 50);
            $table->unsignedInteger('size'); // bytes
            $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('petty_cash_entries');
    }
};
