<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('uid')->unique();
            $table->string('name');
            $table->string('token_hash')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->string('firmware')->nullable();
            $table->smallInteger('rssi')->nullable();
            $table->boolean('is_online')->default(false);
            $table->unsignedInteger('config_version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
