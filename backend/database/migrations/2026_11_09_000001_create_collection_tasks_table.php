<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')
                ->constrained('collection_routes')
                ->restrictOnDelete();
            $table->foreignId('bin_id')
                ->constrained('waste_bins')
                ->restrictOnDelete();
            $table->foreignId('collector_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->date('scheduled_date');
            $table->time('scheduled_time')->nullable();
            $table->enum('status', [
                'pending',
                'assigned',
                'in_progress',
                'completed',
                'missed',
                'cancelled',
            ])->default('pending');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Prevent duplicate tasks for the same bin on the same date
            $table->unique(['bin_id', 'scheduled_date'], 'unique_bin_per_day');
            $table->index(['collector_id', 'scheduled_date']);
            $table->index(['route_id', 'scheduled_date']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_tasks');
    }
};
