<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_maintenance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('serviced_on');
            $table->string('service_type', 100);
            $table->unsignedInteger('odometer_km')->nullable();
            $table->decimal('cost_etb', 12, 2)->nullable();
            $table->text('description');
            $table->date('next_service_on')->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'serviced_on']);
        });

        Schema::create('vehicle_assignment_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('route_id')->nullable();
            $table->unsignedBigInteger('collector_id')->nullable();
            $table->string('route_name')->nullable();
            $table->string('collector_name')->nullable();
            $table->string('event_type', 30)->default('assignment');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['vehicle_id', 'created_at']);
        });

        DB::table('vehicles')->whereNotNull('last_maintenance_date')->orderBy('id')->chunkById(500, function ($vehicles): void {
            foreach ($vehicles as $vehicle) {
                DB::table('vehicle_maintenance_records')->insert([
                    'vehicle_id' => $vehicle->id, 'serviced_on' => $vehicle->last_maintenance_date,
                    'service_type' => 'Previous maintenance date',
                    'description' => 'Imported from the vehicle record. Service details were not recorded.',
                    'next_service_on' => $vehicle->next_maintenance_date, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        // Preserve the assignment visible at migration time as a baseline.
        DB::table('vehicles')->where(function ($query): void {
            $query->whereNotNull('assigned_route_id')->orWhereNotNull('assigned_collector_id');
        })->orderBy('id')->chunkById(500, function ($vehicles): void {
            foreach ($vehicles as $vehicle) {
                $collector = $vehicle->assigned_collector_id
                    ? DB::table('users')->find($vehicle->assigned_collector_id) : null;
                DB::table('vehicle_assignment_records')->insert([
                    'vehicle_id' => $vehicle->id, 'route_id' => $vehicle->assigned_route_id,
                    'collector_id' => $vehicle->assigned_collector_id,
                    'route_name' => $vehicle->assigned_route_id ? DB::table('collection_routes')->where('id', $vehicle->assigned_route_id)->value('name') : null,
                    'collector_name' => $collector ? trim($collector->first_name.' '.$collector->last_name) : null,
                    'event_type' => 'baseline', 'created_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_assignment_records');
        Schema::dropIfExists('vehicle_maintenance_records');
    }
};
