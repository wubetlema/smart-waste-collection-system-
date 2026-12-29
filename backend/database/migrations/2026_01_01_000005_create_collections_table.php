<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Logs every time a bin is collected
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bin_id')->constrained('waste_bins')->restrictOnDelete();
            $table->foreignId('collector_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('route_id')->nullable()->constrained('collection_routes')->onDelete('set null');
            $table->tinyInteger('fill_level_at_collection')->nullable();
            $table->decimal('waste_weight_kg', 8, 2)->nullable();
            $table->enum('waste_type', ['general', 'recyclable', 'organic', 'hazardous'])->default('general');
            $table->text('notes')->nullable();
            $table->timestamp('collected_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collections');
    }
};
