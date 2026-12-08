<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->double('ph')->nullable();
            $table->double('water_temp_c')->nullable();
            $table->double('air_temp_c')->nullable();
            $table->double('humidity_pct')->nullable();
            $table->double('water_level_cm')->nullable();
            $table->dateTime('recorded_at');

            $table->index(['pond_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
