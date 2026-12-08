<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->json('payload');
            $table->enum('status', ['pending', 'sent', 'acked', 'failed', 'timeout'])->default('pending');
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('acked_at')->nullable();

            $table->index(['pond_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commands');
    }
};
