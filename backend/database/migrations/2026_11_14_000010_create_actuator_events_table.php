<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actuator_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->enum('actuator', ['heater', 'filter', 'feeder']);
            $table->boolean('state');
            $table->enum('source', ['auto', 'manual', 'interlock', 'schedule']);
            $table->dateTime('at');

            $table->index(['pond_id', 'at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actuator_events');
    }
};
