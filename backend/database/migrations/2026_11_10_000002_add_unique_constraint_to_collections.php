<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a database-level unique constraint on (bin_id, DATE(collected_at))
 * to enforce one collection per bin per day.
 *
 * MySQL does not support functional indexes directly in a Blueprint, so
 * we add a generated/virtual column `collected_date` that extracts the date
 * from `collected_at`, then place a composite unique index on
 * (bin_id, collector_id, collected_date).
 *
 * This means even if two concurrent requests both pass the application-level
 * check, the second INSERT will fail at the database level with a
 * duplicate-key error (SQLSTATE 23000), which the controller catches and
 * converts to a friendly 409 response.
 *
 * The unique key is (bin_id, collector_id, collected_date) rather than
 * just (bin_id, collected_date) because the business rule is:
 *   one collection per COLLECTOR per BIN per DAY.
 * Different collectors may collect the same bin on the same day
 * (e.g., a second run after the first was missed), but one collector
 * cannot create two records for the same bin on the same day.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                'ALTER TABLE `collections` ADD COLUMN `collected_date` DATE GENERATED ALWAYS AS (DATE(`collected_at`)) VIRTUAL'
            );
        } else {
            DB::statement(
                'ALTER TABLE `collections` ADD COLUMN `collected_date` DATE GENERATED ALWAYS AS (DATE(`collected_at`)) STORED AFTER `collected_at`'
            );
        }

        // Step 2: add the unique composite index
        Schema::table('collections', function (Blueprint $table) {
            $table->unique(
                ['bin_id', 'collector_id', 'collected_date'],
                'uq_collection_bin_collector_day'
            );
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropUnique('uq_collection_bin_collector_day');
        });

        DB::statement('ALTER TABLE `collections` DROP COLUMN `collected_date`');
    }
};
