<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('harvest_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pond_id')->constrained('ponds')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('harvested_at');
            $table->unsignedInteger('fish_count')->nullable(); // Jumlah ekor terjual (opsional jika dijual kiloan)
            $table->decimal('total_weight_kg', 10, 2);         // Total berat panen (kg)
            $table->unsignedBigInteger('price_per_kg');        // Harga jual per kg (Rp)
            $table->unsignedBigInteger('total_revenue');       // Total omzet (Rp)
            $table->string('buyer_name', 120)->nullable();     // Nama pengepul/pembeli
            $table->text('notes')->nullable();                 // Catatan tambahan
            $table->timestamps();

            $table->index(['pond_id', 'harvested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('harvest_logs');
    }
};
