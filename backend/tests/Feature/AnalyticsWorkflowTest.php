<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\Report;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WasteBin;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class AnalyticsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_analytics_uses_local_collection_day_tasks_overflow_reports_and_recorded_vehicles(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 10:00:00', 'Africa/Addis_Ababa'));
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $citizen = $this->makeUser('citizen');
        $zone = Zone::create(['name' => 'Analytics Zone', 'code' => 'AZ-1', 'status' => 'active']);
        $collectedBin = $this->makeBin($zone, 'AN-BIN-1');
        $overflowBin = $this->makeBin($zone, 'AN-BIN-2');
        $route = CollectionRoute::create(['name' => 'Analytics Route', 'assigned_collector_id' => $collector->id, 'status' => 'active']);
        $vehicle = Vehicle::create([
            'vehicle_code' => 'AN-VEH-1', 'plate_number' => 'AN-001', 'vehicle_type' => 'truck',
            'capacity_liters' => 1000, 'status' => 'active', 'assigned_route_id' => $route->id,
            'assigned_collector_id' => $collector->id,
        ]);
        $task = CollectionTask::create([
            'route_id' => $route->id, 'bin_id' => $collectedBin->id, 'collector_id' => $collector->id,
            'scheduled_date' => '2026-11-19', 'status' => 'in_progress',
        ]);

        // The timestamp remains on the previous UTC date, while collection_day records the correct local date.
        Collection::create([
            'bin_id' => $collectedBin->id, 'collector_id' => $collector->id, 'route_id' => $route->id,
            'task_id' => $task->id, 'vehicle_id' => $vehicle->id, 'waste_weight_kg' => 12.5,
            'waste_type' => 'organic', 'collected_at' => '2026-11-18 21:30:00', 'collection_day' => '2026-11-19',
        ]);
        $task->update(['status' => 'completed', 'completed_at' => now()]);
        Collection::create([
            'bin_id' => $overflowBin->id, 'collector_id' => $collector->id, 'route_id' => $route->id,
            'waste_weight_kg' => 4.5, 'waste_type' => 'general', 'collected_at' => now(), 'collection_day' => '2026-11-19',
        ]);
        Report::create([
            'citizen_id' => $citizen->id, 'bin_id' => $overflowBin->id, 'zone_id' => $zone->id,
            'issue_type' => 'overflowing_bin', 'location_description' => 'Roadside', 'description' => 'Overflow reported',
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/analytics/admin?from=2026-11-19&to=2026-11-19')
            ->assertOk()
            ->assertJsonPath('summary.collections', 2)
            ->assertJsonPath('summary.collected_weight_kg', 17)
            ->assertJsonPath('summary.completed_tasks', 1)
            ->assertJsonPath('collectors.0.completed_tasks', 1)
            ->assertJsonPath('vehicles.0.collections', 1)
            ->assertJsonPath('summary.unattributed_vehicle_collections', 1)
            ->assertJsonPath('summary.overflow_reports', 1)
            ->assertJsonPath('overflow_bins_list.0.bin_code', 'AN-BIN-2')
            ->assertJsonPath('overflow_bins_list.0.overflow_reports_in_period', 1);

        // Compare by date: SQLite may persist DATE columns with a time component.
        $records = Collection::whereDate('collection_day', '2026-11-19');
        $this->getJson('/api/dashboard/admin?from=2026-11-19&to=2026-11-19')
            ->assertOk()->assertJsonPath('stats.collections_in_range', (clone $records)->count())
            ->assertJsonPath('stats.total_weight_kg', (int) (clone $records)->sum('waste_weight_kg'));
        $this->getJson('/api/stats')->assertOk()
            ->assertJsonPath('active_collectors', User::collectors()->where('status', 'active')->count())
            ->assertJsonPath('zones_covered', Zone::where('status', 'active')->count())
            ->assertJsonPath('total_bins', WasteBin::where('status', '!=', 'inactive')->count());
    }

    public function test_analytics_rejects_reversed_or_overlong_ranges_and_non_admin_access(): void
    {
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);
        $this->getJson('/api/analytics/admin?from=2026-11-20&to=2026-11-19')->assertUnprocessable();
        $this->getJson('/api/analytics/admin?from=2025-01-01&to=2026-11-19')->assertUnprocessable();

        Sanctum::actingAs($this->makeUser('citizen'));
        $this->getJson('/api/analytics/admin')->assertForbidden();
    }

    public function test_collector_history_filters_by_collection_day_and_includes_task_date(): void
    {
        $collector = $this->makeUser('collector');
        $zone = Zone::create(['name' => 'History Zone', 'code' => 'HIST', 'status' => 'active']);
        $bin = $this->makeBin($zone, 'HIST-1');
        $route = CollectionRoute::create(['name' => 'History Route', 'assigned_collector_id' => $collector->id, 'status' => 'active']);
        $task = CollectionTask::create([
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => '2026-11-18', 'status' => 'in_progress',
        ]);
        Collection::create([
            'bin_id' => $bin->id, 'collector_id' => $collector->id, 'route_id' => $route->id,
            'task_id' => $task->id, 'collection_day' => '2026-11-19',
            'collected_at' => '2026-11-18 21:30:00', 'waste_weight_kg' => 12, 'waste_type' => 'general',
        ]);

        Sanctum::actingAs($collector);
        $this->getJson('/api/collector/history?from=2026-11-19&to=2026-11-19')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.task.id', $task->id);
        $this->getJson('/api/collector/history?from=2026-11-18&to=2026-11-18')
            ->assertOk()->assertJsonPath('total', 0);
    }

    public function test_filtered_analytics_matches_collection_records_and_accepts_a_leap_year(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $otherCollector = $this->makeUser('collector');
        $zone = Zone::create(['name' => 'North', 'code' => 'NORTH', 'status' => 'active']);
        $otherZone = Zone::create(['name' => 'South', 'code' => 'SOUTH', 'status' => 'active']);
        $bin = $this->makeBin($zone, 'NORTH-1');
        $otherBin = $this->makeBin($otherZone, 'SOUTH-1');
        $route = CollectionRoute::create(['name' => 'Filtered Route', 'assigned_collector_id' => $collector->id, 'status' => 'active']);

        foreach ([[$bin, $collector, 10], [$bin, $otherCollector, 20], [$otherBin, $collector, 30]] as [$recordBin, $recordCollector, $weight]) {
            Collection::create([
                'bin_id' => $recordBin->id, 'collector_id' => $recordCollector->id, 'route_id' => $route->id,
                'waste_weight_kg' => $weight, 'waste_type' => 'general',
                'collected_at' => '2024-06-15 10:00:00', 'collection_day' => '2024-06-15',
            ]);
        }

        Sanctum::actingAs($admin);
        $count = Collection::where('bin_id', $bin->id)->where('collector_id', $collector->id)
            ->whereBetween('collection_day', ['2024-01-01', '2024-12-31'])->count();
        $weight = (int) Collection::where('bin_id', $bin->id)->where('collector_id', $collector->id)
            ->whereBetween('collection_day', ['2024-01-01', '2024-12-31'])->sum('waste_weight_kg');
        $this->getJson("/api/analytics/admin?from=2024-01-01&to=2024-12-31&zone_id={$zone->id}&collector_id={$collector->id}")
            ->assertOk()->assertJsonPath('summary.collections', $count)
            ->assertJsonPath('summary.collected_weight_kg', $weight)
            ->assertJsonPath('date_range.zone_id', $zone->id)
            ->assertJsonPath('date_range.collector_id', $collector->id)
            ->assertJsonStructure(['generated_at']);
    }

    public function test_collection_flow_attributes_only_a_unique_active_vehicle_to_the_collection(): void
    {
        $collector = $this->makeUser('collector');
        $zone = Zone::create(['name' => 'Vehicle Zone', 'code' => 'VZ-1', 'status' => 'active']);
        $firstBin = $this->makeBin($zone, 'VEH-BIN-1');
        $secondBin = $this->makeBin($zone, 'VEH-BIN-2');
        $route = CollectionRoute::create(['name' => 'Vehicle Route', 'assigned_collector_id' => $collector->id, 'status' => 'active']);
        $route->bins()->attach([$firstBin->id => ['sequence' => 1], $secondBin->id => ['sequence' => 2]]);
        $vehicle = Vehicle::create([
            'vehicle_code' => 'VEH-TEST-1', 'plate_number' => 'VT-001', 'vehicle_type' => 'truck',
            'capacity_liters' => 1000, 'status' => 'active', 'assigned_route_id' => $route->id,
            'assigned_collector_id' => $collector->id,
        ]);

        Sanctum::actingAs($collector);
        $this->postJson("/api/bins/{$firstBin->id}/collect", ['route_id' => $route->id])
            ->assertOk();
        $this->assertDatabaseHas('collections', ['bin_id' => $firstBin->id, 'vehicle_id' => $vehicle->id]);

        Vehicle::create([
            'vehicle_code' => 'VEH-TEST-2', 'plate_number' => 'VT-002', 'vehicle_type' => 'truck',
            'capacity_liters' => 1000, 'status' => 'active', 'assigned_route_id' => $route->id,
            'assigned_collector_id' => $collector->id,
        ]);
        $this->postJson("/api/bins/{$secondBin->id}/collect", ['route_id' => $route->id])
            ->assertOk();
        $this->assertDatabaseHas('collections', ['bin_id' => $secondBin->id, 'vehicle_id' => null]);
    }

    public function test_vehicle_identity_snapshot_survives_vehicle_deletion_and_remains_in_analytics(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 10:00:00', 'Africa/Addis_Ababa'));
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $zone = Zone::create(['name' => 'Snapshot Zone', 'code' => 'SN-1', 'status' => 'active']);
        $bin = $this->makeBin($zone, 'SNAP-BIN');
        $route = CollectionRoute::create(['name' => 'Snapshot Route', 'assigned_collector_id' => $collector->id, 'status' => 'active']);
        $route->bins()->attach($bin->id, ['sequence' => 1]);
        $vehicle = Vehicle::create([
            'vehicle_code' => 'SNAP-VEH-1', 'plate_number' => 'SN-001', 'vehicle_type' => 'truck',
            'capacity_liters' => 1000, 'status' => 'active', 'assigned_route_id' => $route->id,
            'assigned_collector_id' => $collector->id,
        ]);

        Sanctum::actingAs($collector);
        $this->postJson("/api/bins/{$bin->id}/collect", ['route_id' => $route->id])->assertOk();
        $collection = Collection::where('bin_id', $bin->id)->firstOrFail();
        $this->assertSame('SNAP-VEH-1', $collection->vehicle_code_snapshot);
        $this->assertSame('SN-001', $collection->vehicle_plate_snapshot);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/vehicles/{$vehicle->id}")->assertOk();
        $this->assertDatabaseHas('collections', [
            'id' => $collection->id,
            'vehicle_id' => null,
            'vehicle_code_snapshot' => 'SNAP-VEH-1',
            'vehicle_plate_snapshot' => 'SN-001',
        ]);

        $this->getJson('/api/analytics/admin?from=2026-11-19&to=2026-11-19')
            ->assertOk()->assertJsonPath('vehicles.0.vehicle_code', 'SNAP-VEH-1')
            ->assertJsonPath('vehicles.0.plate_number', 'SN-001')
            ->assertJsonPath('vehicles.0.status', 'deleted');
    }

    public function test_xlsx_export_returns_a_valid_multi_sheet_workbook(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The PHP zip extension is required to verify XLSX output.');
        }
        Sanctum::actingAs($this->makeUser('admin'));
        $response = $this->get('/api/analytics/admin/export.xlsx?from=2026-11-19&to=2026-11-19');
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($path));
        $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $this->assertStringContainsString('Report Period', $zip->getFromName('xl/workbook.xml'));
        $period = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('2026-11-19', $period);
        $this->assertStringContainsString('generated_at', $period);
        $this->assertStringContainsString('No collections in the selected period and filters.', $period);
        $zip->close();
    }

    private function makeUser(string $role): User
    {
        static $id = 0;
        $id++;

        return User::create([
            'first_name' => ucfirst($role), 'last_name' => 'Analytics'.$id,
            'email' => $role.$id.'@analytics.test', 'role' => $role,
            'password' => Hash::make('CorrectPass123'), 'status' => 'active',
        ]);
    }

    private function makeBin(Zone $zone, string $code): WasteBin
    {
        return WasteBin::create([
            'bin_code' => $code, 'zone_id' => $zone->id, 'location_description' => $code,
            'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 50, 'status' => 'active',
        ]);
    }
}
