<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('species_thresholds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('species_id')->constrained('species')->cascadeOnDelete();
            $table->enum('metric', ['ph', 'water_temp_c', 'water_level_cm']);
            $table->double('crit_min')->nullable();
            $table->double('ideal_min')->nullable();
            $table->double('ideal_max')->nullable();
            $table->double('crit_max')->nullable();
            $table->timestamps();

            $table->unique(['species_id', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('species_thresholds');
    }
};
