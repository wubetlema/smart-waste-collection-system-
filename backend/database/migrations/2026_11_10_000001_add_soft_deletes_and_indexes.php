<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrity migration:
 *
 * 1. waste_bins      — add deleted_at (soft delete) + fill_level/status/zone_id indexes
 * 2. route_bins      — add UNIQUE(route_id, bin_id) to prevent duplicates
 * 3. collections     — add collector_id / collected_at / bin_id indexes (trend queries)
 * 4. reports         — add citizen_id/status/zone_id/assigned_to/created_at indexes
 * 5. collection_routes — add assigned_collector_id and status indexes
 * 6. users           — add role/status indexes (used in every scope query)
 * 7. schedules       — add route_id / zone_id / day_of_week indexes
 *
 * Note: this migration does NOT change any foreign key. collections.bin_id keeps its original
 * ON DELETE rule; history is protected by soft-deleting bins (WasteBin uses SoftDeletes).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. waste_bins: soft delete column + performance indexes ──
        Schema::table('waste_bins', function (Blueprint $table) {
            $table->softDeletes();                              // deleted_at
            $table->index('fill_level', 'idx_bins_fill');     // used in full-bin queries
            $table->index('status', 'idx_bins_status');   // used in filter queries
            $table->index('zone_id', 'idx_bins_zone');     // used in zone lookups
            $table->index('waste_type', 'idx_bins_type');     // used in waste-type filter
        });

        // ── 2. route_bins: prevent duplicate route→bin assignments ──
        Schema::table('route_bins', function (Blueprint $table) {
            // Drop the existing PK-only structure and add a unique composite
            $table->unique(['route_id', 'bin_id'], 'uq_route_bin');
            $table->index('route_id', 'idx_rb_route');
            $table->index('bin_id', 'idx_rb_bin');
        });

        // ── 3. collections: performance indexes ──
        Schema::table('collections', function (Blueprint $table) {
            $table->index('collector_id', 'idx_col_collector');
            $table->index('collected_at', 'idx_col_date');     // used in trend queries
            $table->index('bin_id', 'idx_col_bin');
        });

        // ── 4. reports: performance indexes ──
        Schema::table('reports', function (Blueprint $table) {
            $table->index('citizen_id', 'idx_rep_citizen');
            $table->index('status', 'idx_rep_status');     // used in dashboard counts
            $table->index('zone_id', 'idx_rep_zone');
            $table->index('assigned_to', 'idx_rep_assigned');
            $table->index('created_at', 'idx_rep_date');
        });

        // ── 5. collection_routes: collector index ──
        Schema::table('collection_routes', function (Blueprint $table) {
            $table->index('assigned_collector_id', 'idx_routes_collector');
            $table->index('status', 'idx_routes_status');
        });

        // ── 6. users: role + status indexes (used in every scope) ──
        Schema::table('users', function (Blueprint $table) {
            $table->index('role', 'idx_users_role');
            $table->index('status', 'idx_users_status');
        });

        // ── 7. schedules: indexes ──
        Schema::table('schedules', function (Blueprint $table) {
            $table->index('route_id', 'idx_sch_route');
            $table->index('zone_id', 'idx_sch_zone');
            $table->index('day_of_week', 'idx_sch_day');
        });
    }

    public function down(): void
    {
        Schema::table('waste_bins', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropIndex('idx_bins_fill');
            $table->dropIndex('idx_bins_status');
            $table->dropIndex('idx_bins_zone');
            $table->dropIndex('idx_bins_type');
        });

        Schema::table('route_bins', function (Blueprint $table) {
            $table->dropUnique('uq_route_bin');
            $table->dropIndex('idx_rb_route');
            $table->dropIndex('idx_rb_bin');
        });

        Schema::table('collections', function (Blueprint $table) {
            $table->dropIndex('idx_col_collector');
            $table->dropIndex('idx_col_date');
            $table->dropIndex('idx_col_bin');
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex('idx_rep_citizen');
            $table->dropIndex('idx_rep_status');
            $table->dropIndex('idx_rep_zone');
            $table->dropIndex('idx_rep_assigned');
            $table->dropIndex('idx_rep_date');
        });

        Schema::table('collection_routes', function (Blueprint $table) {
            $table->dropIndex('idx_routes_collector');
            $table->dropIndex('idx_routes_status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_role');
            $table->dropIndex('idx_users_status');
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->dropIndex('idx_sch_route');
            $table->dropIndex('idx_sch_zone');
            $table->dropIndex('idx_sch_day');
        });
    }
};
