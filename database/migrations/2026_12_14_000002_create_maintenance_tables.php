<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            // The request stays when the account that sent it is deleted.
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 20); // electrical, sanitary, fixing or other
            $table->string('priority', 10)->default('normal'); // low, normal or urgent
            $table->text('description');
            $table->string('status', 20)->default('submitted')->index();
            $table->string('assigned_to')->nullable();
            $table->text('notes')->nullable(); // admins only
            $table->unsignedBigInteger('cost_cents')->nullable(); // USD, integer cents
            // The expense its cost was charged with. Deleting that expense lets the cost be charged again.
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('maintenance_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // request, before or after
            $table->string('path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['maintenance_request_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_photos');
        Schema::dropIfExists('maintenance_requests');
    }
};
