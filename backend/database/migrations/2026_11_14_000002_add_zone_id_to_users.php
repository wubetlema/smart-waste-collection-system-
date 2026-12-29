<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
        });

        $zones = DB::table('zones')->get(['id', 'code', 'name', 'kebele']);
        foreach (DB::table('users')->whereNotNull('zone')->get(['id', 'zone']) as $user) {
            $legacyZone = trim((string) $user->zone);
            $zoneNumber = preg_match('/^zone\s*(\d+)/i', $legacyZone, $matches) === 1
                ? (int) $matches[1]
                : null;

            $zone = $zones->first(function (object $candidate) use ($legacyZone, $zoneNumber): bool {
                if (strcasecmp($candidate->code, $legacyZone) === 0
                    || strcasecmp($candidate->name, $legacyZone) === 0
                    || strcasecmp((string) $candidate->kebele, $legacyZone) === 0) {
                    return true;
                }

                return $zoneNumber !== null
                    && preg_match('/^ZONE-0*'.$zoneNumber.'$/i', $candidate->code) === 1;
            });

            if ($zone) {
                DB::table('users')->where('id', $user->id)->update(['zone_id' => $zone->id]);
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('zone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('zone')->nullable();
        });

        foreach (DB::table('users')->whereNotNull('zone_id')->get(['id', 'zone_id']) as $user) {
            $zoneName = DB::table('zones')->where('id', $user->zone_id)->value('name');
            DB::table('users')->where('id', $user->id)->update(['zone' => $zoneName]);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('zone_id');
        });
    }
};
