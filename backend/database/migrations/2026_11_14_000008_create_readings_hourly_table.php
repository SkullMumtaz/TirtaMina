<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readings_hourly', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->dateTime('hour_at');

            foreach (['ph', 'water_temp_c', 'air_temp_c', 'humidity_pct', 'water_level_cm'] as $metric) {
                $table->double("{$metric}_avg")->nullable();
                $table->double("{$metric}_min")->nullable();
                $table->double("{$metric}_max")->nullable();
            }

            $table->unsignedInteger('sample_count')->default(0);

            $table->unique(['pond_id', 'hour_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readings_hourly');
    }
};
