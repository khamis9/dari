<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Services the company does for a property or a client (the catalogue is in App\Enums\ServiceType and
 * ServiceSubtype). Each time one falls due is a service item: open until it is done (or paid), then it keeps
 * its date, amount and the expense it was charged with. Money in USD integer cents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            // Exactly one of the two: a property (its client is the owner), or a client without a property.
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('subtype', 30);
            $table->string('title')->nullable();
            $table->string('frequency', 20);
            // The date the schedule is counted from, so a service on the 31st does not drift after February.
            $table->date('anchor_on')->nullable();
            $table->string('status', 20)->default('planned')->index();
            $table->unsignedBigInteger('cost_cents')->nullable(); // usual cost each time
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['type', 'subtype']);
        });

        Schema::create('service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->date('due_on')->nullable();
            $table->date('done_on')->nullable(); // null = open; paid on, for a follow-up payment
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            // The expense it was charged with. Deleting that expense lets it be charged again.
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            // Follow-up payments: the admins were reminded 7 days before, and on the due date. Once each.
            $table->timestamp('due_soon_notified_at')->nullable();
            $table->timestamp('due_notified_at')->nullable();
            $table->timestamps();

            $table->index(['done_on', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_items');
        Schema::dropIfExists('services');
    }
};
