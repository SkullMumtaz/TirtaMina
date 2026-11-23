<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commands', function (Blueprint $table) {
            $table->index(['status', 'created_at']);
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->index(['pond_id', 'is_read', 'opened_at']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->index(['is_online', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::table('commands', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropIndex(['pond_id', 'is_read', 'opened_at']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropIndex(['is_online', 'last_seen_at']);
        });
    }
};
