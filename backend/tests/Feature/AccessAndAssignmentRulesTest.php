<?php

namespace Tests\Feature;

use App\Models\CollectionRoute;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Server-side enforcement of ownership and assignment rules:
 *  1. citizens report only inside their own zone,
 *  2. collectors only see bins on their own active routes,
 *  3. tasks are only created / started for usable routes and operational bins,
 *  4. administrators cannot create citizen accounts (which would bypass approval).
 */
class AccessAndAssignmentRulesTest extends TestCase
{
    use RefreshDatabase;

    // ── 1. Report creation ─────────────────────────────────────────────

    public function test_citizen_without_a_zone_cannot_submit_reports(): void
    {
        Sanctum::actingAs($this->makeUser('citizen'));

        $this->postJson('/api/reports', $this->reportPayload())->assertUnprocessable();

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_admin_can_assign_a_zone_to_an_existing_citizen_and_enable_report_submission(): void
    {
        $citizen = $this->makeUser('citizen');
        $zone = $this->makeZone('ASSIGNED');
        Sanctum::actingAs($this->makeUser('admin'));

        $this->putJson("/api/users/{$citizen->id}", ['zone_id' => $zone->id])
            ->assertOk()
            ->assertJsonPath('data.zone_id', $zone->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'entity_id' => $citizen->id]);

        // Fresh instance: the model still predates the zone assignment above, and actingAs
        // would otherwise authenticate a stale citizen without a zone.
        Sanctum::actingAs($citizen->fresh());
        $this->postJson('/api/reports', $this->reportPayload())->assertCreated();
        $this->assertDatabaseHas('reports', ['citizen_id' => $citizen->id, 'zone_id' => $zone->id]);
    }

    public function test_citizen_cannot_report_for_a_zone_other_than_their_own(): void
    {
        $home = $this->makeZone('HOME');
        $other = $this->makeZone('OTHER');
        Sanctum::actingAs($this->makeUser('citizen', ['zone_id' => $home->id]));

        $this->postJson('/api/reports', $this->reportPayload(['zone_id' => $other->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('zone_id');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_citizen_cannot_report_a_bin_that_belongs_to_another_zone(): void
    {
        $home = $this->makeZone('HOME');
        $foreignBin = $this->makeBin($this->makeZone('OTHER'));
        Sanctum::actingAs($this->makeUser('citizen', ['zone_id' => $home->id]));

        $this->postJson('/api/reports', $this->reportPayload(['bin_id' => $foreignBin->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bin_id');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_inactive_and_deleted_bins_cannot_be_reported(): void
    {
        $zone = $this->makeZone('HOME');
        $inactive = $this->makeBin($zone, ['status' => 'inactive']);
        $deleted = $this->makeBin($zone);
        $deleted->delete();
        Sanctum::actingAs($this->makeUser('citizen', ['zone_id' => $zone->id]));

        $this->postJson('/api/reports', $this->reportPayload(['bin_id' => $inactive->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('bin_id');
        $this->postJson('/api/reports', $this->reportPayload(['bin_id' => $deleted->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('bin_id');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_citizen_can_report_a_damaged_bin_in_their_zone_and_the_zone_comes_from_the_account(): void
    {
        $zone = $this->makeZone('HOME');
        $damaged = $this->makeBin($zone, ['status' => 'damaged']);
        Sanctum::actingAs($this->makeUser('citizen', ['zone_id' => $zone->id]));

        $this->postJson('/api/reports', $this->reportPayload([
            'issue_type' => 'damaged_bin',
            'bin_id' => $damaged->id,
            'zone_id' => $zone->id, // matching zone is accepted
        ]))->assertCreated()
            ->assertJsonPath('data.bin_id', $damaged->id)
            ->assertJsonPath('data.zone_id', $zone->id);
    }

    public function test_report_without_a_bin_is_filed_under_the_citizens_zone(): void
    {
        $zone = $this->makeZone('HOME');
        Sanctum::actingAs($this->makeUser('citizen', ['zone_id' => $zone->id]));

        $this->postJson('/api/reports', $this->reportPayload())
            ->assertCreated()
            ->assertJsonPath('data.zone_id', $zone->id);
    }

    // ── 2. Bin visibility ──────────────────────────────────────────────

    public function test_collectors_only_see_bins_on_their_own_active_routes(): void
    {
        $zone = $this->makeZone('VIS');
        $collector = $this->makeUser('collector');
        $otherCollector = $this->makeUser('collector');

        $mine1 = $this->makeBin($zone);
        $mine2 = $this->makeBin($zone);
        $theirs = $this->makeBin($zone);
        $onInactiveRoute = $this->makeBin($zone);
        $unrelated = $this->makeBin($zone);

        $this->makeRoute($collector, [$mine1, $mine2]);
        $this->makeRoute($otherCollector, [$theirs]);
        $this->makeRoute($collector, [$onInactiveRoute], 'inactive');

        Sanctum::actingAs($collector);

        $ids = collect($this->getJson('/api/bins?per_page=100')->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();
        $this->assertSame([$mine1->id, $mine2->id], $ids);

        $this->getJson("/api/bins/{$mine1->id}")->assertOk();
        foreach ([$theirs, $onInactiveRoute, $unrelated] as $bin) {
            $this->getJson("/api/bins/{$bin->id}")->assertForbidden();
        }

        // Administrators still see everything.
        Sanctum::actingAs($this->makeUser('admin'));
        $this->assertCount(5, $this->getJson('/api/bins?per_page=100')->assertOk()->json('data'));
    }

    public function test_collector_loses_access_when_the_route_is_reassigned_or_deactivated(): void
    {
        $zone = $this->makeZone('VIS');
        $collector = $this->makeUser('collector');
        $successor = $this->makeUser('collector');
        $bin = $this->makeBin($zone);
        $route = $this->makeRoute($collector, [$bin]);

        Sanctum::actingAs($collector);
        $this->getJson("/api/bins/{$bin->id}")->assertOk();

        $route->update(['assigned_collector_id' => $successor->id]);
        $this->getJson("/api/bins/{$bin->id}")->assertForbidden();

        Sanctum::actingAs($successor);
        $this->getJson("/api/bins/{$bin->id}")->assertOk();

        $route->update(['status' => 'inactive']);
        $this->getJson("/api/bins/{$bin->id}")->assertForbidden();
    }

    // ── 3. Collection tasks ────────────────────────────────────────────

    public function test_tasks_cannot_be_assigned_on_routes_that_are_not_active(): void
    {
        $zone = $this->makeZone('TSK');
        $collector = $this->makeUser('collector');
        Sanctum::actingAs($this->makeUser('admin'));

        foreach (['inactive', 'suspended'] as $status) {
            $bin = $this->makeBin($zone);
            $route = $this->makeRoute($collector, [$bin], $status);

            $this->postJson('/api/tasks', $this->taskPayload($route, $bin, $collector))->assertUnprocessable();
        }

        $this->assertDatabaseCount('collection_tasks', 0);
    }

    public function test_tasks_cannot_be_assigned_for_bins_that_are_not_operational(): void
    {
        $zone = $this->makeZone('TSK');
        $collector = $this->makeUser('collector');
        $damaged = $this->makeBin($zone, ['status' => 'damaged']);
        $inactive = $this->makeBin($zone, ['status' => 'inactive']);
        $full = $this->makeBin($zone, ['fill_level' => 90]);
        $route = $this->makeRoute($collector, [$damaged, $inactive, $full]);
        Sanctum::actingAs($this->makeUser('admin'));

        $this->postJson('/api/tasks', $this->taskPayload($route, $damaged, $collector))->assertUnprocessable();
        $this->postJson('/api/tasks', $this->taskPayload($route, $inactive, $collector))->assertUnprocessable();
        $this->postJson('/api/tasks', $this->taskPayload($route, $full, $collector))->assertCreated(); // "full" is operational

        $this->assertDatabaseCount('collection_tasks', 1);
    }

    public function test_tasks_require_the_collector_assigned_to_the_route_and_one_task_per_bin_per_day(): void
    {
        $zone = $this->makeZone('TSK');
        $collector = $this->makeUser('collector');
        $stranger = $this->makeUser('collector');
        $bin = $this->makeBin($zone);
        $route = $this->makeRoute($collector, [$bin]);
        Sanctum::actingAs($this->makeUser('admin'));

        $this->postJson('/api/tasks', $this->taskPayload($route, $bin, $stranger))->assertUnprocessable();

        $this->postJson('/api/tasks', $this->taskPayload($route, $bin, $collector))->assertCreated();
        $this->postJson('/api/tasks', $this->taskPayload($route, $bin, $collector))->assertConflict();

        $this->assertDatabaseCount('collection_tasks', 1);
    }

    public function test_past_task_dates_require_explicit_historical_record_override(): void
    {
        $collector = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone('HIST'));
        $route = $this->makeRoute($collector, [$bin]);
        Sanctum::actingAs($this->makeUser('admin'));
        $payload = $this->taskPayload($route, $bin, $collector);
        $payload['scheduled_date'] = today()->subDay()->toDateString();

        $this->postJson('/api/tasks', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('collection_tasks', 0);

        $this->postJson('/api/tasks', $payload + ['allow_historical' => true])->assertCreated();
        // DATE columns can be persisted with a time component on SQLite; compare by date.
        $this->assertTrue(
            DB::table('collection_tasks')->where('bin_id', $bin->id)
                ->whereDate('scheduled_date', $payload['scheduled_date'])->exists(),
            'The historical task must be stored for the requested calendar date.',
        );
    }

    public function test_starting_a_task_rechecks_route_assignment_and_bin_state(): void
    {
        $zone = $this->makeZone('TSK');
        $collector = $this->makeUser('collector');
        $successor = $this->makeUser('collector');
        $bins = [$this->makeBin($zone), $this->makeBin($zone), $this->makeBin($zone), $this->makeBin($zone), $this->makeBin($zone)];
        $route = $this->makeRoute($collector, $bins);

        Sanctum::actingAs($this->makeUser('admin'));
        $tasks = array_map(
            fn (WasteBin $bin) => $this->postJson('/api/tasks', $this->taskPayload($route, $bin, $collector))
                ->assertCreated()->json('data.id'),
            $bins,
        );

        Sanctum::actingAs($collector);
        $start = fn (int $id) => $this->patchJson("/api/collector/tasks/{$id}/status", ['status' => 'in_progress']);

        // Route deactivated after the task was created → cannot start, but can still report it as missed.
        $route->update(['status' => 'inactive']);
        $start($tasks[0])->assertUnprocessable();
        $this->assertDatabaseHas('collection_tasks', ['id' => $tasks[0], 'status' => 'assigned']);
        $this->patchJson("/api/collector/tasks/{$tasks[0]}/status", ['status' => 'missed'])->assertOk();

        // Route re-assigned to someone else.
        $route->update(['status' => 'active', 'assigned_collector_id' => $successor->id]);
        $start($tasks[1])->assertUnprocessable();

        // Bin damaged in the meantime.
        $route->update(['assigned_collector_id' => $collector->id]);
        $bins[2]->update(['status' => 'damaged']);
        $start($tasks[2])->assertUnprocessable();

        // Everything is in order again → starts normally.
        $start($tasks[3])->assertOk();
        $this->assertDatabaseHas('collection_tasks', ['id' => $tasks[3], 'status' => 'in_progress']);

        // Route deleted.
        $route->delete();
        $start($tasks[4])->assertUnprocessable();
        $this->assertDatabaseHas('collection_tasks', ['id' => $tasks[4], 'status' => 'assigned']);
    }

    // ── 4. Account creation by administrators ──────────────────────────

    public function test_administrators_cannot_create_citizen_accounts_but_can_create_staff(): void
    {
        Sanctum::actingAs($this->makeUser('admin'));
        $base = ['first_name' => 'New', 'last_name' => 'Person', 'password' => 'CorrectPass123'];

        $this->postJson('/api/users', $base + ['email' => 'new.citizen@example.test', 'role' => 'citizen'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'new.citizen@example.test']);

        $this->postJson('/api/users', $base + ['email' => 'new.collector@example.test', 'role' => 'collector'])->assertCreated();
        $this->postJson('/api/users', $base + ['email' => 'new.admin@example.test', 'role' => 'admin'])->assertCreated();
    }

    // ── helpers ────────────────────────────────────────────────────────

    private function reportPayload(array $overrides = []): array
    {
        return array_merge([
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Near the market',
            'description' => 'The bin needs attention.',
        ], $overrides);
    }

    private function taskPayload(CollectionRoute $route, WasteBin $bin, User $collector): array
    {
        return [
            'route_id' => $route->id,
            'bin_id' => $bin->id,
            'collector_id' => $collector->id,
            'scheduled_date' => now()->addDay()->toDateString(),
        ];
    }

    /** @param  array<int, WasteBin>  $bins */
    private function makeRoute(User $collector, array $bins, string $status = 'active'): CollectionRoute
    {
        static $sequence = 0;
        $sequence++;

        $route = CollectionRoute::create([
            'name' => "Rules route {$sequence}",
            'assigned_collector_id' => $collector->id,
            'frequency' => 'daily',
            'status' => $status,
        ]);
        foreach (array_values($bins) as $index => $bin) {
            $route->bins()->attach($bin->id, ['sequence' => $index + 1]);
        }

        return $route;
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create(array_merge([
            'first_name' => ucfirst($role),
            'last_name' => "Rules{$sequence}",
            'email' => "rules.{$role}.{$sequence}@example.test",
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ], $overrides));
    }

    private function makeZone(string $code): Zone
    {
        return Zone::create(['name' => "Zone {$code}", 'code' => $code, 'status' => 'active']);
    }

    private function makeBin(Zone $zone, array $overrides = []): WasteBin
    {
        static $sequence = 0;
        $sequence++;

        return WasteBin::create(array_merge([
            'bin_code' => "RULE-BIN-{$sequence}",
            'zone_id' => $zone->id,
            'location_description' => 'Test location',
            'waste_type' => 'general',
            'capacity_liters' => 240,
            'fill_level' => 50,
            'status' => 'active',
        ], $overrides));
    }
}
