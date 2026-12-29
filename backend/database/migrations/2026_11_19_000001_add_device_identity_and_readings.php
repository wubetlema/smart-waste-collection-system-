<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table): void {
            $table->string('device_code', 100)->nullable();
            $table->unique('device_code', 'devices_device_code_unique');
            $table->unique('bin_id', 'devices_bin_id_unique');
        });

        foreach (DB::table('devices')->join('waste_bins', 'waste_bins.id', '=', 'devices.bin_id')
            ->get(['devices.id', 'waste_bins.bin_code']) as $device) {
            DB::table('devices')->where('id', $device->id)
                ->update(['device_code' => $device->bin_code.'-SENSOR']);
        }
        Schema::table('devices', function (Blueprint $table): void {
            $table->string('device_code', 100)->nullable(false)->change();
        });

        Schema::create('device_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->string('reading_id', 100);
            $table->unsignedTinyInteger('fill_level');
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->unique(['device_id', 'reading_id']);
            $table->index(['device_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_readings');
        Schema::table('devices', function (Blueprint $table): void {
            $table->dropUnique('devices_bin_id_unique');
            $table->dropUnique('devices_device_code_unique');
            $table->dropColumn('device_code');
        });
    }
};
