<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('collections', 'collection_day')) {
            return;
        }

        if (Schema::hasColumn('collections', 'collected_date')) {
            Schema::table('collections', function (Blueprint $table): void {
                $table->dropUnique('uq_collection_bin_collector_day');
                $table->dropColumn('collected_date');
            });
        }

        Schema::table('collections', function (Blueprint $table): void {
            $table->date('collection_day')->nullable();
        });

        $dateExpression = DB::getDriverName() === 'sqlite'
            ? "DATE(collected_at, '+3 hours')"
            : 'DATE(collected_at)';
        DB::statement("UPDATE collections SET collection_day = {$dateExpression}");

        $duplicates = DB::table('collections')
            ->select('bin_id', 'collector_id', 'collection_day')
            ->whereNotNull('collection_day')
            ->groupBy('bin_id', 'collector_id', 'collection_day')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            DB::table('collections')
                ->where('bin_id', $duplicate->bin_id)
                ->where('collector_id', $duplicate->collector_id)
                ->where('collection_day', $duplicate->collection_day)
                ->update(['collection_day' => null]);
        }

        Schema::table('collections', function (Blueprint $table): void {
            $table->unique(['bin_id', 'collector_id', 'collection_day'], 'uq_collection_bin_collector_day');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('collections', 'collection_day')) {
            return;
        }

        Schema::table('collections', function (Blueprint $table): void {
            $table->dropUnique('uq_collection_bin_collector_day');
            $table->dropColumn('collection_day');
        });

        $generatedType = DB::getDriverName() === 'sqlite' ? 'VIRTUAL' : 'STORED';
        DB::statement(
            "ALTER TABLE `collections` ADD COLUMN `collected_date` DATE GENERATED ALWAYS AS (DATE(`collected_at`)) {$generatedType}"
        );
        Schema::table('collections', function (Blueprint $table): void {
            $table->unique(['bin_id', 'collector_id', 'collected_date'], 'uq_collection_bin_collector_day');
        });
    }
};
