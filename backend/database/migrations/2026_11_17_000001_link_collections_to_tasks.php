<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->foreignId('task_id')->nullable()->unique()
                ->constrained('collection_tasks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->dropUnique('collections_task_id_unique');
            $table->dropConstrainedForeignId('task_id');
        });
    }
};
