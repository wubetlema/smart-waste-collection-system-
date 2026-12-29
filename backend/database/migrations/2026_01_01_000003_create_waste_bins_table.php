<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waste_bins', function (Blueprint $table) {
            $table->id();
            $table->string('bin_code')->unique();      // e.g. BIN-001
            $table->foreignId('zone_id')->constrained('zones')->restrictOnDelete();
            $table->string('location_description');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->enum('waste_type', ['general', 'recyclable', 'organic', 'hazardous'])->default('general');
            $table->integer('capacity_liters')->default(240);
            $table->tinyInteger('fill_level')->default(0);   // 0–100 %
            $table->enum('status', ['active', 'full', 'damaged', 'inactive'])->default('active');
            $table->timestamp('last_collected_at')->nullable();
            $table->boolean('is_smart')->default(false);     // IoT sensor equipped
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waste_bins');
    }
};
