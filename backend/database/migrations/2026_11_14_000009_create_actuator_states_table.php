<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actuator_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->enum('actuator', ['heater', 'filter', 'feeder']);
            $table->string('mode')->default('manual');
            $table->boolean('is_on')->default(false);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['pond_id', 'actuator']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actuator_states');
    }
};
