<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->string('vehicle_code_snapshot', 30)->nullable()->after('vehicle_id');
            $table->string('vehicle_plate_snapshot', 20)->nullable()->after('vehicle_code_snapshot');
        });

        DB::table('collections')->whereNotNull('vehicle_id')->orderBy('id')->chunkById(500, function ($collections): void {
            $vehicles = DB::table('vehicles')->whereIn('id', $collections->pluck('vehicle_id')->unique())
                ->get(['id', 'vehicle_code', 'plate_number'])->keyBy('id');
            foreach ($collections as $collection) {
                $vehicle = $vehicles->get($collection->vehicle_id);
                if ($vehicle) {
                    DB::table('collections')->where('id', $collection->id)->update([
                        'vehicle_code_snapshot' => $vehicle->vehicle_code,
                        'vehicle_plate_snapshot' => $vehicle->plate_number,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->dropColumn(['vehicle_code_snapshot', 'vehicle_plate_snapshot']);
        });
    }
};
