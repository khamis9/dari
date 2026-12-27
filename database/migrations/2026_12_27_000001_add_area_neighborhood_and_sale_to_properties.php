<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Buildings and standalone properties: المنطقة العقارية and الحي.
            $table->string('cadastral_area')->nullable();
            $table->string('neighborhood')->nullable();
            // Units and standalone properties, seen by admins only.
            $table->boolean('for_sale')->default(false);
            $table->unsignedBigInteger('asking_price_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['cadastral_area', 'neighborhood', 'for_sale', 'asking_price_cents']);
        });
    }
};
