<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('waste_transfers', function (Blueprint $table): void {
            $table->decimal('collection_weight_kg', 8, 2)->nullable()->after('weight_kg');
            $table->decimal('weight_difference_kg', 8, 2)->nullable()->after('collection_weight_kg');
            $table->decimal('weight_difference_percent', 7, 2)->nullable()->after('weight_difference_kg');
            $table->boolean('has_weight_discrepancy')->default(false)->after('weight_difference_percent');
        });
    }

    public function down(): void
    {
        Schema::table('waste_transfers', function (Blueprint $table): void {
            $table->dropColumn([
                'collection_weight_kg', 'weight_difference_kg',
                'weight_difference_percent', 'has_weight_discrepancy',
            ]);
        });
    }
};
