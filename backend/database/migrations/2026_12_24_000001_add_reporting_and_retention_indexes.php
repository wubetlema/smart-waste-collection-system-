<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Query and retention indexes for frequently filtered tables.
 *
 * Existing single-column indexes already cover users.email (unique),
 * users.role/status, waste_bins.zone/status/fill_level/waste_type,
 * collections.collector/bin/collected_at, reports.citizen/status/zone/assigned,
 * collection_tasks.collector+scheduled_date / route+scheduled_date / status,
 * notifications.user_id+read_at / user_id+created_at, and the disposal-center /
 * collector + delivered_at composites on waste_transfers.
 *
 * This migration adds only what is still missing:
 *   users          — (role,status) composite for role-scope status filters,
 *                    zone_id for zone membership lookups;
 *   waste_bins     — (zone_id,status) composite for zone listings that filter status;
 *   collections     — (collector_id,collected_at) and (bin_id,collected_at) composites
 *                    for per-collector / per-bin history ranges, collection_day for
 *                    daily tonnage analytics;
 *   reports        — (assigned_to,status) for the collector's assigned-report list,
 *                    (status,created_at) for status-over-time dashboards;
 *   collection_tasks — (status,scheduled_date) for overdue and status-by-day queries;
 *   notifications  — created_at alone, so retention deletes do not scan per-user indexes;
 *   audit_logs     — created_at alone, for the retention window and date-range listing;
 *   device_readings — (device_id,reported_at) for sensor history ordered by report time;
 *   waste_transfers — delivered_at alone, for cross-center date-range reports.
 *
 * Verified against SQLite (tests) and MySQL (schema reference dump).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->index(['role', 'status'], 'idx_users_role_status');
            $table->index('zone_id', 'idx_users_zone');
        });

        Schema::table('waste_bins', function (Blueprint $table): void {
            $table->index(['zone_id', 'status'], 'idx_bins_zone_status');
        });

        Schema::table('collections', function (Blueprint $table): void {
            $table->index(['collector_id', 'collected_at'], 'idx_col_collector_date');
            $table->index(['bin_id', 'collected_at'], 'idx_col_bin_date');
            $table->index('collection_day', 'idx_col_day');
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->index(['assigned_to', 'status'], 'idx_rep_assigned_status');
            $table->index(['status', 'created_at'], 'idx_rep_status_created');
        });

        Schema::table('collection_tasks', function (Blueprint $table): void {
            $table->index(['status', 'scheduled_date'], 'idx_tasks_status_date');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->index('created_at', 'idx_notifications_created');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->index('created_at', 'idx_audit_created');
        });

        Schema::table('device_readings', function (Blueprint $table): void {
            $table->index(['device_id', 'reported_at'], 'idx_readings_device_reported');
        });

        Schema::table('waste_transfers', function (Blueprint $table): void {
            $table->index('delivered_at', 'idx_transfers_delivered');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('idx_users_role_status');
            $table->dropIndex('idx_users_zone');
        });

        Schema::table('waste_bins', function (Blueprint $table): void {
            $table->dropIndex('idx_bins_zone_status');
        });

        Schema::table('collections', function (Blueprint $table): void {
            $table->dropIndex('idx_col_collector_date');
            $table->dropIndex('idx_col_bin_date');
            $table->dropIndex('idx_col_day');
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->dropIndex('idx_rep_assigned_status');
            $table->dropIndex('idx_rep_status_created');
        });

        Schema::table('collection_tasks', function (Blueprint $table): void {
            $table->dropIndex('idx_tasks_status_date');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('idx_notifications_created');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('idx_audit_created');
        });

        Schema::table('device_readings', function (Blueprint $table): void {
            $table->dropIndex('idx_readings_device_reported');
        });

        Schema::table('waste_transfers', function (Blueprint $table): void {
            $table->dropIndex('idx_transfers_delivered');
        });
    }
};
