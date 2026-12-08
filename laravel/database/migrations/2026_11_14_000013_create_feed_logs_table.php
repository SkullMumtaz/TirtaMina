<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feed_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->enum('source', ['manual', 'schedule']);
            $table->unsignedSmallInteger('duration_s');
            $table->double('est_grams')->nullable();
            $table->enum('result', ['ok', 'failed', 'skipped']);
            $table->string('reason')->nullable();
            $table->dateTime('fed_at');
            $table->foreignUuid('command_id')->nullable()->constrained('commands')->nullOnDelete();

            $table->index(['pond_id', 'fed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_logs');
    }
};
