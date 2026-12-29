<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_code', 30)->unique();  // e.g. VEH-001
            $table->string('plate_number', 20)->unique();  // e.g. AM-342-AB
            $table->enum('vehicle_type', [
                'truck',
                'pickup',
                'motorcycle',
                'compactor',
                'other',
            ])->default('truck');
            $table->integer('capacity_liters')->default(0);
            $table->enum('status', [
                'active',
                'maintenance',
                'retired',
                'inactive',
            ])->default('active');
            $table->foreignId('assigned_route_id')
                ->nullable()
                ->constrained('collection_routes')
                ->onDelete('set null');
            $table->foreignId('assigned_collector_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->date('last_maintenance_date')->nullable();
            $table->date('next_maintenance_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
