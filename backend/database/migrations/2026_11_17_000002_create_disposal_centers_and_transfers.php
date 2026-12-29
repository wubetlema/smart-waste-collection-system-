<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disposal_centers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('address');
            $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('capacity_tons', 10, 2)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('waste_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('collection_id')->unique()->constrained('collections')->restrictOnDelete();
            $table->foreignId('disposal_center_id')->constrained('disposal_centers')->restrictOnDelete();
            $table->foreignId('collector_id')->constrained('users')->restrictOnDelete();
            $table->decimal('weight_kg', 8, 2);
            $table->timestamp('delivered_at');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['disposal_center_id', 'delivered_at']);
            $table->index(['collector_id', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waste_transfers');
        Schema::dropIfExists('disposal_centers');
    }
};
