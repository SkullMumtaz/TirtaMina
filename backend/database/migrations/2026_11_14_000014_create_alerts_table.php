<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->enum('type', ['threshold', 'offline', 'sensor_fault', 'command_failed', 'interlock']);
            $table->string('metric')->nullable();
            $table->enum('severity', ['info', 'warning', 'danger']);
            $table->double('value')->nullable();
            $table->string('message');
            $table->boolean('is_read')->default(false);
            $table->dateTime('opened_at');
            $table->dateTime('resolved_at')->nullable();

            $table->index(['pond_id', 'resolved_at', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
