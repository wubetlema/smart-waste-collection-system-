<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDashboardFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_activity_log_is_paginated_and_searchable(): void
    {
        $admin = User::create([
            'first_name' => 'Audit', 'last_name' => 'Admin', 'email' => 'audit-admin@example.test',
            'role' => 'admin', 'password' => Hash::make('CorrectPass123'), 'status' => 'active',
        ]);
        DB::table('audit_logs')->insert([
            ['user_id' => $admin->id, 'action' => 'bin.created', 'entity_type' => 'WasteBin', 'entity_id' => 7, 'description' => 'Created test bin', 'created_at' => now()],
            ['user_id' => $admin->id, 'action' => 'route.updated', 'entity_type' => 'CollectionRoute', 'entity_id' => 3, 'description' => 'Changed route', 'created_at' => now()->subDay()],
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/activity?search=test%20bin')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.action', 'bin.created')
            ->assertJsonPath('data.0.first_name', 'Audit');
    }

    public function test_analytics_date_zone_and_collector_filters_scope_the_export_data(): void
    {
        $admin = $this->user('admin');
        $collectorOne = $this->user('collector');
        $collectorTwo = $this->user('collector');
        $zoneOne = $this->zone('FILTER-A');
        $zoneTwo = $this->zone('FILTER-B');
        $binOne = $this->bin($zoneOne, 'FILTER-BIN-A');
        $binTwo = $this->bin($zoneTwo, 'FILTER-BIN-B');
        foreach ([[$binOne, $collectorOne], [$binTwo, $collectorTwo]] as [$bin, $collector]) {
            Collection::create([
                'bin_id' => $bin->id, 'collector_id' => $collector->id, 'waste_type' => 'general',
                'waste_weight_kg' => 10, 'collected_at' => now(), 'collection_day' => today(),
            ]);
        }

        Sanctum::actingAs($admin);
        $base = 'from='.today()->toDateString().'&to='.today()->toDateString();
        $this->getJson("/api/analytics/admin?{$base}&zone_id={$zoneOne->id}&collector_id={$collectorOne->id}")
            ->assertOk()->assertJsonPath('summary.collections', 1)->assertJsonPath('summary.collected_weight_kg', 10)
            ->assertJsonPath('date_range.zone', $zoneOne->name)
            ->assertJsonPath('date_range.collector', trim($collectorOne->first_name.' '.$collectorOne->last_name));
        $this->getJson("/api/analytics/admin?{$base}&zone_id={$zoneOne->id}&collector_id={$collectorTwo->id}")
            ->assertOk()->assertJsonPath('summary.collections', 0);
    }

    private function user(string $role): User
    {
        $key = uniqid();

        return User::create([
            'first_name' => ucfirst($role), 'last_name' => 'Dashboard', 'email' => "$role-$key@example.test",
            'role' => $role, 'password' => Hash::make('CorrectPass123'), 'status' => 'active',
        ]);
    }

    private function zone(string $code): Zone
    {
        return Zone::create(['name' => $code, 'code' => $code, 'status' => 'active']);
    }

    private function bin(Zone $zone, string $code): WasteBin
    {
        return WasteBin::create([
            'bin_code' => $code, 'zone_id' => $zone->id, 'location_description' => $code,
            'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 0, 'status' => 'active',
        ]);
    }
}
