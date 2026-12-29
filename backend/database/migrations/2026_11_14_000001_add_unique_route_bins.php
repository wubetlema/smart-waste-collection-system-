<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The earlier integrity migration already creates this index. Keep
        // this historical migration safe for installations that ran it.
        $indexes = collect(Schema::getIndexes('route_bins'));
        if (! $indexes->contains(fn (array $index): bool => $index['name'] === 'uq_route_bin')) {
            Schema::table('route_bins', function (Blueprint $table): void {
                $table->unique(['route_id', 'bin_id'], 'uq_route_bin');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('route_bins'));
        if ($indexes->contains(fn (array $index): bool => $index['name'] === 'uq_route_bin')) {
            Schema::table('route_bins', function (Blueprint $table): void {
                $table->dropUnique('uq_route_bin');
            });
        }
    }
};
