<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An apartment's share of one expense.
        Schema::create('charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            // Restrict: an apartment with money history cannot be deleted by accident.
            $table->foreignId('apartment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents'); // USD, integer cents
            $table->timestamps();

            $table->unique(['expense_id', 'apartment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
    }
};
