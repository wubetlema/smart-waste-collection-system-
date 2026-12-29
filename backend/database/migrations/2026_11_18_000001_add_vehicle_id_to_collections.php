<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->foreignId('vehicle_id')->nullable()->after('task_id')
                ->constrained('vehicles')->nullOnDelete();
            $table->index(['vehicle_id', 'collection_day'], 'idx_col_vehicle_day');
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->dropIndex('idx_col_vehicle_day');
            $table->dropConstrainedForeignId('vehicle_id');
        });
    }
};
