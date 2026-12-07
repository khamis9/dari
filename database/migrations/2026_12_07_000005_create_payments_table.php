<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents'); // USD, integer cents
            $table->date('payment_date');
            $table->string('method', 20)->default('cash');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['apartment_id', 'payment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
