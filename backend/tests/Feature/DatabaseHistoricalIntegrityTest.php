<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseHistoricalIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_zone_unassigns_citizens_without_deleting_them(): void
    {
        $zone = $this->zone();
        $citizen = $this->user('citizen', ['zone_id' => $zone->id]);

        $zone->delete();

        $this->assertDatabaseHas('users', ['id' => $citizen->id, 'zone_id' => null]);
    }

    public function test_zone_with_bins_cannot_be_deleted_and_citizens_and_bins_remain(): void
    {
        $zone = $this->zone();
        $citizen = $this->user('citizen', ['zone_id' => $zone->id]);
        $bin = WasteBin::create([
            'bin_code' => 'ZB-'.uniqid(), 'zone_id' => $zone->id, 'location_description' => 'Test',
            'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 0, 'status' => 'active',
        ]);

        try {
            $zone->delete();
            $this->fail('A zone with related operational records must be protected.');
        } catch (QueryException) {
            $this->assertDatabaseHas('users', ['id' => $citizen->id, 'zone_id' => $zone->id]);
            $this->assertDatabaseHas('waste_bins', ['id' => $bin->id, 'zone_id' => $zone->id]);
        }
    }

    public function test_bin_with_collection_history_soft_deletes_and_preserves_the_records(): void
    {
        [$bin, $collector, $route] = $this->collectionFixture();
        $collection = Collection::create([
            'bin_id' => $bin->id, 'collector_id' => $collector->id, 'route_id' => $route->id,
            'waste_type' => 'general', 'collected_at' => now(),
        ]);

        // Bins use soft deletes precisely so historical collections survive removal;
        // the API additionally refuses to delete a bin that still has history.
        $bin->delete();

        $this->assertSoftDeleted('waste_bins', ['id' => $bin->id]);
        $this->assertDatabaseHas('collections', ['id' => $collection->id, 'bin_id' => $bin->id]);
    }

    public function test_database_unique_constraints_prevent_duplicate_collection_and_task(): void
    {
        [$bin, $collector, $route] = $this->collectionFixture();
        $collection = [
            'bin_id' => $bin->id, 'collector_id' => $collector->id, 'route_id' => $route->id,
            'waste_type' => 'general', 'collected_at' => now(), 'collection_day' => today(),
        ];
        Collection::create($collection);

        try {
            Collection::create($collection);
            $this->fail('The collection unique index must reject a duplicate.');
        } catch (QueryException) {
            $this->assertDatabaseCount('collections', 1);
        }

        $task = ['route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(), 'status' => 'pending'];
        CollectionTask::create($task);
        try {
            CollectionTask::create($task);
            $this->fail('The task unique index must reject a duplicate.');
        } catch (QueryException) {
            $this->assertDatabaseCount('collection_tasks', 1);
        }
    }

    public function test_database_rejects_invalid_foreign_keys_and_preserves_audit_when_user_is_deleted(): void
    {
        try {
            DB::table('waste_bins')->insert([
                'bin_code' => 'BAD-FK', 'zone_id' => 99999999, 'location_description' => 'Invalid',
                'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 0,
                'status' => 'active', 'is_smart' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('The zone foreign key must reject an invalid reference.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('waste_bins', ['bin_code' => 'BAD-FK']);
        }

        $user = $this->user('admin');
        DB::table('audit_logs')->insert([
            'user_id' => $user->id, 'action' => 'test', 'entity_type' => 'Test',
            'description' => 'Historical audit row', 'created_at' => now(),
        ]);
        $auditId = DB::table('audit_logs')->value('id');
        $user->delete();
        $this->assertDatabaseHas('audit_logs', ['id' => $auditId, 'user_id' => null]);

        [$bin, $collector, $route] = $this->collectionFixture();
        $task = CollectionTask::create([
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(), 'status' => 'pending',
        ]);
        try {
            $collector->delete();
            $this->fail('A collector with task history must not cascade-delete that history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('collection_tasks', ['id' => $task->id, 'collector_id' => $collector->id]);
        }
    }

    private function collectionFixture(): array
    {
        $zone = $this->zone();
        $bin = WasteBin::create([
            'bin_code' => 'DBI-'.uniqid(), 'zone_id' => $zone->id, 'location_description' => 'Test',
            'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 10, 'status' => 'active',
        ]);
        $collector = $this->user('collector');
        $route = CollectionRoute::create(['name' => 'Historical integrity route', 'assigned_collector_id' => $collector->id, 'status' => 'active']);

        return [$bin, $collector, $route];
    }

    private function zone(): Zone
    {
        $code = 'DI-'.uniqid();

        return Zone::create(['name' => $code, 'code' => $code, 'status' => 'active']);
    }

    private function user(string $role, array $extra = []): User
    {
        $key = uniqid();

        return User::create(array_merge([
            'first_name' => ucfirst($role), 'last_name' => 'Integrity', 'email' => "$role-$key@example.test",
            'role' => $role, 'password' => Hash::make('CorrectPass123'), 'status' => 'active',
        ], $extra));
    }
}
