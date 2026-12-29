<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_routes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('assigned_collector_id')->nullable()
                ->constrained('users')->onDelete('set null');
            $table->decimal('total_distance_km', 8, 2)->nullable();
            $table->time('start_time')->nullable();
            $table->enum('frequency', ['daily', 'alternate', 'weekly'])->default('daily');
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            $table->timestamps();
        });

        // Pivot: which bins belong to which route (ordered)
        Schema::create('route_bins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained('collection_routes')->onDelete('cascade');
            $table->foreignId('bin_id')->constrained('waste_bins')->onDelete('cascade');
            $table->integer('sequence')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_bins');
        Schema::dropIfExists('collection_routes');
    }
};
