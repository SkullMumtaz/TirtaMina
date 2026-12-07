<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 32)->default('operator')->change();
        });

        Schema::table('devices', function (Blueprint $table): void {
            $table->string('device_code', 64)->nullable()->unique()->after('uid');
            $table->string('claim_code_hash')->nullable()->after('token_hash');
            $table->string('device_token_hash')->nullable()->after('claim_code_hash');
            $table->enum('status', ['unclaimed', 'claimed'])->default('unclaimed')->after('device_token_hash');
            $table->foreignId('pond_id')->nullable()->after('status')->constrained('ponds')->nullOnDelete();
        });

        Schema::table('ponds', function (Blueprint $table): void {
            $table->foreignId('owner_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
        });

        // Backfill existing device records and claimed pond associations.
        DB::table('devices')->update([
            'device_code' => DB::raw('uid'),
            'device_token_hash' => DB::raw('token_hash'),
        ]);

        $linkedPonds = DB::table('ponds')
            ->whereNotNull('device_id')
            ->get(['id', 'device_id']);

        foreach ($linkedPonds as $pond) {
            DB::table('devices')
                ->where('id', $pond->device_id)
                ->update([
                    'status' => 'claimed',
                    'pond_id' => $pond->id,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('ponds', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_id');
        });

        Schema::table('devices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pond_id');
            $table->dropUnique(['device_code']);
            $table->dropColumn(['device_code', 'claim_code_hash', 'device_token_hash', 'status']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 32)->default('operator')->change();
        });
    }
};
