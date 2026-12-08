<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ponds', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('species_id')->constrained('species')->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->unique()->constrained('devices')->nullOnDelete();
            $table->double('heater_on_below_c')->nullable();
            $table->double('heater_off_above_c')->nullable();
            $table->enum('filter_mode', ['manual', 'cycle'])->default('manual');
            $table->unsignedSmallInteger('filter_on_min')->default(15);
            $table->unsignedSmallInteger('filter_every_h')->default(2);
            $table->unsignedSmallInteger('feed_max_per_day')->default(6);
            $table->unsignedSmallInteger('feed_min_gap_min')->default(60);
            $table->unsignedSmallInteger('feed_max_duration_s')->default(30);
            $table->double('grams_per_second')->nullable();
            $table->dateTime('calibrated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ponds');
    }
};
