<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->date('announcement_date');
            $table->timestamps();

            $table->index(['building_id', 'announcement_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
