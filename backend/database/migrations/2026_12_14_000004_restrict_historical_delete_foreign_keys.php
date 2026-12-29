<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing SQLite databases cannot safely rebuild collections because it has a
        // generated column migration. Fresh SQLite schemas use the corrected base migrations.
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $this->replaceForeignKey('waste_bins', 'zone_id', 'zones', 'restrict');
        $this->replaceForeignKey('collections', 'bin_id', 'waste_bins', 'restrict');
        $this->replaceForeignKey('collections', 'collector_id', 'users', 'restrict');
        $this->replaceForeignKey('schedules', 'zone_id', 'zones', 'restrict');
        $this->replaceForeignKey('collection_tasks', 'route_id', 'collection_routes', 'restrict');
        $this->replaceForeignKey('collection_tasks', 'bin_id', 'waste_bins', 'restrict');
        $this->replaceForeignKey('collection_tasks', 'collector_id', 'users', 'restrict');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $this->replaceForeignKey('waste_bins', 'zone_id', 'zones', 'cascade');
        $this->replaceForeignKey('collections', 'bin_id', 'waste_bins', 'cascade');
        $this->replaceForeignKey('collections', 'collector_id', 'users', 'cascade');
        $this->replaceForeignKey('schedules', 'zone_id', 'zones', 'cascade');
        $this->replaceForeignKey('collection_tasks', 'route_id', 'collection_routes', 'cascade');
        $this->replaceForeignKey('collection_tasks', 'bin_id', 'waste_bins', 'cascade');
        $this->replaceForeignKey('collection_tasks', 'collector_id', 'users', 'cascade');
    }

    private function replaceForeignKey(string $tableName, string $column, string $references, string $deleteRule): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($column): void {
            $table->dropForeign([$column]);
        });

        Schema::table($tableName, function (Blueprint $table) use ($column, $references, $deleteRule): void {
            $table->foreign($column)->references('id')->on($references)->onDelete($deleteRule);
        });
    }
};
