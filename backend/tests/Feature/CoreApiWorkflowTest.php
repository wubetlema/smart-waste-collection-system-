<?php

namespace Tests\Feature;

use App\Mail\MissedCollection;
use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\Notification;
use App\Models\Report;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WasteBin;
use App\Models\WasteTransfer;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoreApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_and_invalid_password_is_rejected(): void
    {
        $admin = $this->makeUser('admin');

        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'CorrectPass123',
        ])->assertOk()->assertJsonPath('user.role', 'admin')->assertJsonStructure(['token']);

        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'incorrect',
        ])->assertUnprocessable();
    }

    public function test_returns_401_with_request_correlation_id_for_unauthenticated_api_request(): void
    {
        $requestId = 'a4f59f7d-1b9f-4a5b-9c1e-3d3aa2f82eb9';

        $this->withHeader('X-Request-ID', $requestId)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertHeader('X-Request-ID', $requestId);
    }

    public function test_citizen_registration_creates_pending_account_without_session_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'first_name' => 'New',
            'last_name' => 'Citizen',
            'email' => 'new.citizen@example.test',
            'password' => 'CitizenPass123',
            'password_confirmation' => 'CitizenPass123',
        ]);

        $response->assertCreated()->assertJsonMissingPath('token');
        $this->assertDatabaseHas('users', [
            'email' => 'new.citizen@example.test',
            'role' => 'citizen',
            'status' => 'pending',
        ]);
    }

    public function test_citizen_registration_validation_pending_login_and_admin_approval_flow(): void
    {
        $payload = [
            'first_name' => 'New',
            'last_name' => 'Citizen',
            'email' => 'approval.flow@example.test',
            'password' => 'CitizenPass123',
            'password_confirmation' => 'CitizenPass123',
            // zone_id is intentionally omitted: it is optional at registration.
        ];

        $this->postJson('/api/auth/register', $payload)
            ->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('user.status', 'pending');

        $this->postJson('/api/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/auth/register', array_merge($payload, [
            'email' => 'invalid.phone@example.test',
            'phone' => 'not-a-phone',
        ]))->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->postJson('/api/auth/register', array_merge($payload, [
            'email' => 'weak.password@example.test',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/auth/login', [
            'email' => $payload['email'],
            'password' => $payload['password'],
        ])->assertForbidden();

        $citizen = User::where('email', $payload['email'])->firstOrFail();
        $admin = $this->makeUser('admin');
        $adminToken = $admin->createToken('approval-test')->plainTextToken;
        config(['mail.default' => 'array']);
        $this->withToken($adminToken)
            ->patchJson("/api/users/{$citizen->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('email_notification', 'not_configured');

        $this->postJson('/api/auth/login', [
            'email' => $payload['email'],
            'password' => $payload['password'],
        ])->assertOk()->assertJsonPath('user.status', 'active')->assertJsonStructure(['token']);
    }

    public function test_admin_can_approve_pending_citizens_and_account_is_notified(): void
    {
        $admin = $this->makeUser('admin');
        $citizen = $this->makeUser('citizen');
        $citizen->update(['status' => 'pending']);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$citizen->id}/approve")->assertOk();
        $this->assertDatabaseHas('users', ['id' => $citizen->id, 'status' => 'active']);
        $this->assertDatabaseHas('notifications', ['user_id' => $citizen->id, 'type' => 'system']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'citizen.approved', 'entity_id' => $citizen->id]);
    }

    public function test_admin_can_assign_and_reject_reports_and_collector_can_resolve_without_losing_assignment(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $citizen = $this->makeUser('citizen');
        $report = Report::create([
            'citizen_id' => $citizen->id, 'issue_type' => 'other',
            'location_description' => 'Main road', 'description' => 'Overflowing bin', 'status' => 'pending',
        ]);
        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/assign", ['collector_id' => $collector->id])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $collector->id, 'type' => 'task_assigned']);
        Sanctum::actingAs($collector);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Collected.'])->assertOk();
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'assigned_to' => $collector->id, 'status' => 'resolved']);
        $this->assertDatabaseHas('notifications', ['user_id' => $citizen->id, 'type' => 'report_update']);

        Sanctum::actingAs($admin);
        $rejectable = Report::create([
            'citizen_id' => $citizen->id, 'issue_type' => 'other',
            'location_description' => 'Side road', 'description' => 'Duplicate report', 'status' => 'pending',
        ]);
        $this->patchJson("/api/reports/{$rejectable->id}/reject", ['rejection_reason' => 'Duplicate'])->assertOk();
        $this->assertDatabaseHas('reports', ['id' => $rejectable->id, 'status' => 'rejected']);
        // Three report_update notifications: assignment (pending → in_progress), resolution and rejection.
        $this->assertSame(3, Notification::where('user_id', $citizen->id)->where('type', 'report_update')->count());
    }

    public function test_only_admins_or_the_assigned_collector_can_resolve_or_reject_reports(): void
    {
        $admin = $this->makeUser('admin');
        $assignedCollector = $this->makeUser('collector');
        $otherCollector = $this->makeUser('collector');
        $citizen = $this->makeUser('citizen');
        $makeAssignedReport = fn (User $collector, string $description): Report => Report::create([
            'citizen_id' => $citizen->id,
            'assigned_to' => $collector->id,
            'issue_type' => 'other',
            'location_description' => 'Main road',
            'description' => $description,
            'status' => 'in_progress',
        ]);

        $assignedForResolve = $makeAssignedReport($assignedCollector, 'Assigned report to resolve');
        $assignedForReject = $makeAssignedReport($assignedCollector, 'Assigned report to reject');
        $anotherCollectorsReport = $makeAssignedReport($otherCollector, 'Not assigned to caller');

        Sanctum::actingAs($assignedCollector);
        $this->patchJson("/api/reports/{$anotherCollectorsReport->id}/resolve", [
            'resolution_notes' => 'Attempt by another collector.',
        ])->assertForbidden();
        $this->patchJson("/api/reports/{$anotherCollectorsReport->id}/reject", [
            'rejection_reason' => 'Attempt by another collector.',
        ])->assertForbidden();
        $this->assertDatabaseHas('reports', ['id' => $anotherCollectorsReport->id, 'status' => 'in_progress']);

        $this->patchJson("/api/reports/{$assignedForResolve->id}/resolve", [
            'resolution_notes' => 'The reported issue was addressed.',
        ])->assertOk();
        $this->patchJson("/api/reports/{$assignedForReject->id}/reject", [
            'rejection_reason' => 'The report is a duplicate.',
        ])->assertOk();
        $this->assertDatabaseHas('reports', ['id' => $assignedForResolve->id, 'assigned_to' => $assignedCollector->id, 'status' => 'resolved']);
        $this->assertDatabaseHas('reports', ['id' => $assignedForReject->id, 'assigned_to' => $assignedCollector->id, 'status' => 'rejected']);

        Sanctum::actingAs($admin);
        $adminActionReport = Report::create([
            'citizen_id' => $citizen->id,
            'issue_type' => 'other',
            'location_description' => 'Side street',
            'description' => 'Unassigned report for administrator action',
        ]);
        $this->patchJson("/api/reports/{$adminActionReport->id}/resolve", [
            'resolution_notes' => 'Administrator resolved the report.',
        ])->assertOk();
    }

    public function test_password_reset_token_changes_password_and_cannot_be_reused(): void
    {
        $user = $this->makeUser('citizen');
        $token = Password::broker()->createToken($user);
        $payload = [
            'email' => $user->email, 'token' => $token,
            'password' => 'NewPassword456', 'password_confirmation' => 'NewPassword456',
        ];
        $this->postJson('/api/auth/reset-password', $payload)->assertOk();
        $this->assertTrue(Hash::check('NewPassword456', $user->fresh()->password));
        $this->postJson('/api/auth/reset-password', $payload)->assertUnprocessable();
    }

    public function test_schedules_are_scoped_for_citizens_and_admin_can_manage_them(): void
    {
        $admin = $this->makeUser('admin');
        $citizen = $this->makeUser('citizen');
        $zone = $this->makeZone();
        $citizen->update(['zone_id' => $zone->id]);
        $route = CollectionRoute::create(['name' => 'Schedule route', 'frequency' => 'daily', 'status' => 'active']);
        $visible = Schedule::create(['route_id' => $route->id, 'zone_id' => $zone->id, 'day_of_week' => 'monday', 'pickup_time' => '09:30', 'is_active' => true]);
        Schedule::create(['route_id' => $route->id, 'zone_id' => $this->makeZone()->id, 'day_of_week' => 'tuesday', 'pickup_time' => '10:00', 'is_active' => true]);
        Sanctum::actingAs($citizen);
        $this->getJson('/api/schedules')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);

        Sanctum::actingAs($admin);
        $this->postJson('/api/schedules', ['route_id' => $route->id, 'zone_id' => $zone->id, 'day_of_week' => 'friday', 'pickup_time' => '08:00'])->assertCreated();
        $this->putJson('/api/settings', ['system_name' => 'SmartWaste Test'])->assertOk();
        $this->assertDatabaseHas('system_settings', ['key' => 'system_name', 'value' => 'SmartWaste Test']);
        $this->postJson('/api/zones', ['name' => 'New Zone', 'code' => 'NEW-01'])->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'zone.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.updated']);
    }

    public function test_admin_can_assign_tasks_and_vehicles_and_collector_can_update_task_status(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $zone = $this->makeZone();
        $bin = $this->makeBin($zone);
        $route = CollectionRoute::create([
            'name' => 'Task route', 'assigned_collector_id' => $collector->id,
            'frequency' => 'daily', 'status' => 'active',
        ]);
        $route->bins()->attach($bin->id, ['sequence' => 1]);
        Sanctum::actingAs($admin);

        $task = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(), 'scheduled_time' => '09:15',
        ])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('notifications', ['user_id' => $collector->id, 'type' => 'task_assigned']);
        $this->postJson('/api/vehicles', [
            'plate_number' => 'KW-123-AB', 'vehicle_type' => 'truck', 'capacity_liters' => 5000,
        ])->assertCreated();
        $vehicle = Vehicle::where('plate_number', 'KW-123-AB')->firstOrFail();
        $this->putJson("/api/vehicles/{$vehicle->id}", [
            'assigned_route_id' => $route->id, 'assigned_collector_id' => $collector->id,
        ])->assertOk();
        $this->assertDatabaseHas('vehicles', [
            'id' => $vehicle->id, 'assigned_route_id' => $route->id, 'assigned_collector_id' => $collector->id,
        ]);

        Sanctum::actingAs($collector);
        $this->getJson('/api/collector/tasks')->assertOk()->assertJsonPath('data.0.id', $task);
        $this->patchJson("/api/collector/tasks/{$task}/status", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/collector/tasks/{$task}/status", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/collector/tasks/{$task}/status", ['status' => 'completed'])->assertUnprocessable();
        $collectionPayload = [
            'idempotency_key' => 'b2b61b58-2616-4d4b-a969-4396c1688d52',
            'route_id' => $route->id, 'task_id' => $task, 'waste_weight_kg' => 18.5, 'notes' => 'Collected and weighed.',
        ];
        $this->postJson("/api/bins/{$bin->id}/collect", $collectionPayload)->assertOk();
        // Replaying the same offline request after a lost response returns the
        // original success instead of a duplicate-collection conflict.
        $this->postJson("/api/bins/{$bin->id}/collect", $collectionPayload)->assertOk();
        $this->assertDatabaseCount('collections', 1);
        $this->assertDatabaseHas('collection_tasks', ['id' => $task, 'status' => 'completed']);
        $this->assertDatabaseHas('collections', [
            'bin_id' => $bin->id, 'collector_id' => $collector->id, 'task_id' => $task, 'waste_weight_kg' => 18.5,
        ]);
        $this->assertDatabaseHas('waste_bins', ['id' => $bin->id, 'fill_level' => 0, 'status' => 'active']);
        $this->patchJson("/api/collector/tasks/{$task}/status", ['status' => 'missed'])->assertUnprocessable();
        // Recording a collection for a task that already completed is a duplicate conflict
        // (409), consistent with the duplicate-collection response for the same bin/day.
        $this->postJson("/api/bins/{$bin->id}/collect", [
            'route_id' => $route->id, 'task_id' => $task,
        ])->assertStatus(409);

        Sanctum::actingAs($admin);
        $missedBin = $this->makeBin($zone);
        $route->bins()->attach($missedBin->id, ['sequence' => 2]);
        $missedTask = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $missedBin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');
        Sanctum::actingAs($collector);
        $this->patchJson("/api/collector/tasks/{$missedTask}/status", ['status' => 'missed'])->assertOk();
        $this->assertDatabaseMissing('collections', ['task_id' => $missedTask]);
        // A collect aimed at a missed task is a state conflict (409), matching the
        // implicit duplicate/missed-task response two lines below.
        $this->postJson("/api/bins/{$missedBin->id}/collect", [
            'route_id' => $route->id, 'task_id' => $missedTask,
        ])->assertStatus(409);
        $this->postJson("/api/bins/{$missedBin->id}/collect", ['route_id' => $route->id])->assertConflict();

        Sanctum::actingAs($admin);
        $implicitBin = $this->makeBin($zone);
        $route->bins()->attach($implicitBin->id, ['sequence' => 3]);
        $implicitTask = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $implicitBin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');
        Sanctum::actingAs($collector);
        $this->patchJson("/api/collector/tasks/{$implicitTask}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/bins/{$implicitBin->id}/collect", ['route_id' => $route->id])->assertOk();
        $this->assertDatabaseHas('collection_tasks', ['id' => $implicitTask, 'status' => 'completed']);
        $this->assertDatabaseHas('collections', ['task_id' => $implicitTask, 'bin_id' => $implicitBin->id]);
    }

    public function test_bin_becoming_full_notifies_administrators_and_route_collector(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone(), ['fill_level' => 84]);
        $route = CollectionRoute::create([
            'name' => 'Full bin alert route', 'assigned_collector_id' => $collector->id,
            'frequency' => 'daily', 'status' => 'active',
        ]);
        $route->bins()->attach($bin->id, ['sequence' => 1]);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/bins/{$bin->id}/fill-level", ['fill_level' => 85])->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'type' => 'bin_full', 'entity_id' => $bin->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $collector->id, 'type' => 'bin_full', 'entity_id' => $bin->id]);
    }

    public function test_missed_collection_queues_email_for_active_administrators(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $admin = $this->makeUser('admin');
        $this->makeUser('admin')->update(['status' => 'inactive']);
        $collector = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone());
        $route = CollectionRoute::create([
            'name' => 'Missed collection route', 'assigned_collector_id' => $collector->id,
            'frequency' => 'daily', 'status' => 'active',
        ]);
        $route->bins()->attach($bin->id, ['sequence' => 1]);
        Sanctum::actingAs($admin);
        $task = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($collector);
        $this->patchJson("/api/collector/tasks/{$task}/status", ['status' => 'missed'])->assertOk();

        Mail::assertQueued(MissedCollection::class);
        $this->assertDatabaseHas('collection_tasks', ['id' => $task, 'status' => 'missed']);
    }

    public function test_role_restrictions_protect_dashboards_routes_and_user_management(): void
    {
        $citizen = $this->makeUser('citizen');
        Sanctum::actingAs($citizen);

        $this->getJson('/api/dashboard/admin')->assertForbidden();
        $this->postJson('/api/routes', ['name' => 'Restricted route'])->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();

        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);
        $this->postJson('/api/routes', ['name' => 'Admin route', 'status' => 'inactive'])->assertCreated();
        $this->getJson('/api/users')->assertOk();
    }

    public function test_collector_route_listing_is_scoped_to_their_assigned_routes(): void
    {
        $collector = $this->makeUser('collector');
        $anotherCollector = $this->makeUser('collector');
        $zone = $this->makeZone();
        $firstRoute = CollectionRoute::create([
            'name' => 'Assigned route',
            'assigned_collector_id' => $collector->id,
            'frequency' => 'daily',
            'status' => 'active',
        ]);
        $secondRoute = CollectionRoute::create([
            'name' => 'Another collector route',
            'assigned_collector_id' => $anotherCollector->id,
            'frequency' => 'weekly',
            'status' => 'active',
        ]);
        $firstRoute->bins()->attach($this->makeBin($zone)->id, ['sequence' => 1]);
        $secondRoute->bins()->attach($this->makeBin($zone)->id, ['sequence' => 1]);

        Sanctum::actingAs($collector);
        $this->getJson('/api/routes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Assigned route');

        Sanctum::actingAs($this->makeUser('citizen'));
        $this->getJson('/api/routes')->assertForbidden();
    }

    public function test_citizens_can_submit_reports_and_cannot_read_another_citizens_report(): void
    {
        $citizen = $this->makeUser('citizen');
        $citizen->update(['zone_id' => $this->makeZone()->id]); // citizens may only report inside their zone
        $otherCitizen = $this->makeUser('citizen');
        Sanctum::actingAs($citizen);

        $created = $this->postJson('/api/reports', [
            'issue_type' => 'overflowing_bin',
            'priority' => 'high',
            'location_description' => 'Market entrance',
            'description' => 'The bin is overflowing.',
        ])->assertCreated();

        $reportId = $created->json('data.id');
        $this->assertDatabaseHas('reports', ['id' => $reportId, 'citizen_id' => $citizen->id]);
        $this->getJson("/api/reports/{$reportId}")->assertOk();

        $otherReport = Report::create([
            'citizen_id' => $otherCitizen->id,
            'issue_type' => 'other',
            'location_description' => 'Other street',
            'description' => 'A separate issue.',
            'status' => 'pending',
        ]);

        $this->getJson("/api/reports/{$otherReport->id}")->assertForbidden();
        $this->getJson('/api/reports')->assertJsonCount(1, 'data');
    }

    public function test_report_bin_reference_uses_the_numeric_bin_id(): void
    {
        $citizen = $this->makeUser('citizen');
        $zone = $this->makeZone();
        $citizen->update(['zone_id' => $zone->id]);
        $bin = $this->makeBin($zone);
        Sanctum::actingAs($citizen);
        $payload = [
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Near the market',
            'description' => 'This bin needs attention.',
        ];

        $this->postJson('/api/reports', [...$payload, 'bin_id' => $bin->id])
            ->assertCreated()
            ->assertJsonPath('data.bin_id', $bin->id);
        $this->postJson('/api/reports', [...$payload, 'bin_id' => $bin->bin_code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bin_id');
    }

    public function test_citizen_bin_search_is_zone_scoped_and_returns_nearest_bins_with_status_filter(): void
    {
        $citizen = $this->makeUser('citizen');
        $zone = $this->makeZone();
        $otherZone = $this->makeZone();
        $citizen->update(['zone_id' => $zone->id]);
        $near = $this->makeBin($zone, ['latitude' => 11.085, 'longitude' => 39.739]);
        $far = $this->makeBin($zone, ['latitude' => 11.185, 'longitude' => 39.739]);
        $other = $this->makeBin($otherZone, ['latitude' => 11.0851, 'longitude' => 39.739]);
        Sanctum::actingAs($citizen);

        $this->getJson('/api/bins?per_page=100')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $other->id]);
        $this->getJson('/api/bins?latitude=11.085&longitude=39.739&radius_km=2&per_page=100')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $near->id)
            ->assertJsonPath('data.0.distance_km', 0);

        $damaged = $this->makeBin($zone, ['status' => 'damaged']);
        $this->getJson('/api/bins?status=damaged')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $damaged->id);
    }

    public function test_per_page_is_clamped_to_at_least_one_for_bin_and_report_lists(): void
    {
        $admin = $this->makeUser('admin');
        $citizen = $this->makeUser('citizen');
        $zone = $this->makeZone();
        $this->makeBin($zone);
        $this->makeBin($zone);
        Report::create(['citizen_id' => $citizen->id, 'issue_type' => 'other', 'location_description' => 'A', 'description' => 'First']);
        Report::create(['citizen_id' => $citizen->id, 'issue_type' => 'other', 'location_description' => 'B', 'description' => 'Second']);

        Sanctum::actingAs($admin);
        $this->getJson('/api/bins?per_page=-5')->assertOk()->assertJsonPath('per_page', 1)->assertJsonCount(1, 'data');
        Sanctum::actingAs($citizen);
        $this->getJson('/api/reports?per_page=-5')->assertOk()->assertJsonPath('per_page', 1)->assertJsonCount(1, 'data');
    }

    public function test_routes_and_vehicles_cannot_be_assigned_to_inactive_collectors(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $collector->update(['status' => 'suspended']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/routes', [
            'name' => 'Inactive assignment', 'assigned_collector_id' => $collector->id,
        ])->assertUnprocessable();
        $route = CollectionRoute::create(['name' => 'Unassigned route', 'frequency' => 'daily', 'status' => 'active']);
        $this->putJson("/api/routes/{$route->id}", ['assigned_collector_id' => $collector->id])->assertUnprocessable();
        $vehicle = $this->postJson('/api/vehicles', [
            'plate_number' => 'KW-999-ZZ', 'vehicle_type' => 'truck', 'capacity_liters' => 5000,
        ])->assertCreated()->json('data.id');
        $this->putJson("/api/vehicles/{$vehicle}", ['assigned_collector_id' => $collector->id])->assertUnprocessable();
    }

    public function test_unfinished_tasks_can_be_reassigned_to_the_current_route_collector(): void
    {
        $admin = $this->makeUser('admin');
        $original = $this->makeUser('collector');
        $replacement = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone());
        $route = CollectionRoute::create([
            'name' => 'Reassignment route', 'assigned_collector_id' => $original->id, 'status' => 'active',
        ]);
        $route->bins()->attach($bin->id, ['sequence' => 1]);
        $task = CollectionTask::create([
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $original->id,
            'scheduled_date' => today()->toDateString(), 'status' => 'assigned',
        ]);
        Sanctum::actingAs($original);
        $this->patchJson("/api/collector/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertOk();
        $route->update(['assigned_collector_id' => $replacement->id]);
        $this->getJson('/api/collector/tasks')->assertOk()
            ->assertJsonPath('data.0.start_blocker', 'You are no longer assigned to this route.');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/tasks/{$task->id}/reassign", ['collector_id' => $original->id])->assertUnprocessable();
        $this->patchJson("/api/tasks/{$task->id}/reassign", ['collector_id' => $replacement->id])->assertOk();
        $this->assertDatabaseHas('collection_tasks', [
            'id' => $task->id, 'collector_id' => $replacement->id, 'status' => 'assigned', 'started_at' => null,
        ]);
        $this->assertDatabaseHas('notifications', ['user_id' => $replacement->id, 'type' => 'task_assigned']);

        Sanctum::actingAs($replacement);
        $this->patchJson("/api/collector/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/bins/{$bin->id}/collect", ['route_id' => $route->id, 'task_id' => $task->id])->assertOk();
        Sanctum::actingAs($admin);
        $this->patchJson("/api/tasks/{$task->id}/reassign", ['collector_id' => $replacement->id])->assertUnprocessable();
        $response = $this->getJson('/api/tasks?'.http_build_query([
            'collector_id' => $replacement->id, 'route_id' => $route->id,
            'scheduled_date' => today()->toDateString(), 'status' => 'completed',
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $task->id);
        $this->assertNotNull($response->json('data.0.completed_at'));
        $this->getJson('/api/tasks?'.http_build_query(['collector_id' => $original->id]))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_route_lifecycle_preserves_history_and_requires_confirmation_for_pending_tasks(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $replacement = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone());
        Sanctum::actingAs($admin);

        $this->postJson('/api/routes', ['name' => 'Empty active route'])->assertUnprocessable();
        $empty = $this->postJson('/api/routes', ['name' => 'Draft route', 'status' => 'inactive'])
            ->assertCreated()->json('data.id');
        $this->putJson("/api/routes/{$empty}", ['status' => 'active'])->assertUnprocessable();
        $this->deleteJson("/api/routes/{$empty}")->assertOk();

        $route = $this->postJson('/api/routes', [
            'name' => 'Working route', 'assigned_collector_id' => $collector->id, 'bin_ids' => [$bin->id],
        ])->assertCreated()->json('data.id');
        $this->putJson("/api/routes/{$route}", ['bin_ids' => []])->assertUnprocessable();
        CollectionTask::create([
            'route_id' => $route, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(), 'status' => 'assigned',
        ]);
        $this->putJson("/api/routes/{$route}", ['assigned_collector_id' => $replacement->id])
            ->assertStatus(409)->assertJsonPath('pending_tasks_count', 1);
        $this->putJson("/api/routes/{$route}", [
            'assigned_collector_id' => $replacement->id, 'confirm_collector_change' => true,
        ])->assertOk();
        Collection::create([
            'route_id' => $route, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'waste_type' => 'general', 'collected_at' => now(), 'collection_day' => today()->toDateString(),
        ]);
        $this->deleteJson("/api/routes/{$route}")->assertUnprocessable();
        $this->assertDatabaseHas('collection_routes', ['id' => $route, 'deleted_at' => null]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'route.deleted', 'entity_id' => $route]);
        $this->putJson("/api/routes/{$route}", ['status' => 'inactive'])->assertOk();
        $routes = $this->getJson('/api/routes')->assertOk()->json('data');
        $summary = collect($routes)->firstWhere('id', $route)['summary'];
        $this->assertSame(1, $summary['total_bins']);
        $this->assertSame(1, $summary['completed_collections']);
        $this->assertSame(0, $summary['remaining_collections']);
    }

    public function test_active_routes_require_operational_bins_and_cannot_share_stops(): void
    {
        $admin = $this->makeUser('admin');
        $zone = $this->makeZone();
        $bin = $this->makeBin($zone);
        $damagedBin = $this->makeBin($zone, ['status' => 'damaged']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/routes', ['name' => 'Damaged route', 'bin_ids' => [$damagedBin->id]])
            ->assertUnprocessable();
        $route = $this->postJson('/api/routes', ['name' => 'First route', 'bin_ids' => [$bin->id]])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/routes', ['name' => 'Conflicting route', 'bin_ids' => [$bin->id]])
            ->assertStatus(409);

        $otherRoute = CollectionRoute::create(['name' => 'Inactive route', 'status' => 'inactive']);
        $this->putJson("/api/routes/{$otherRoute->id}", ['bin_ids' => [$bin->id]])->assertOk();
        $this->putJson("/api/routes/{$otherRoute->id}", ['status' => 'active'])->assertStatus(409);
        $this->putJson("/api/routes/{$route}", ['bin_ids' => [$damagedBin->id]])->assertUnprocessable();
    }

    public function test_collection_task_ownership_lifecycle_and_inactive_collector_rules(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $otherCollector = $this->makeUser('collector');
        $inactiveCollector = $this->makeUser('collector');
        $inactiveCollector->update(['status' => 'inactive']);
        $zone = $this->makeZone();
        $bin = $this->makeBin($zone);
        $missedBin = $this->makeBin($zone);
        $inactiveBin = $this->makeBin($zone);
        $route = CollectionRoute::create([
            'name' => 'Lifecycle route', 'assigned_collector_id' => $collector->id, 'status' => 'active',
        ]);
        $route->bins()->attach([$bin->id => ['sequence' => 1], $missedBin->id => ['sequence' => 2]]);
        $inactiveRoute = CollectionRoute::create([
            'name' => 'Inactive collector route', 'assigned_collector_id' => $inactiveCollector->id, 'status' => 'active',
        ]);
        $inactiveRoute->bins()->attach($inactiveBin->id, ['sequence' => 1]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/tasks', [
            'route_id' => $inactiveRoute->id, 'bin_id' => $inactiveBin->id, 'collector_id' => $inactiveCollector->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertUnprocessable();
        $taskId = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');
        $missedTaskId = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $missedBin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($otherCollector);
        $this->patchJson("/api/collector/tasks/{$taskId}/status", ['status' => 'in_progress'])->assertForbidden();
        Sanctum::actingAs($collector);
        $this->patchJson("/api/collector/tasks/{$taskId}/status", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/collector/tasks/{$taskId}/status", ['status' => 'completed'])->assertUnprocessable();
        $this->assertDatabaseMissing('collections', ['task_id' => $taskId]);
        $this->postJson("/api/bins/{$bin->id}/collect", [
            'route_id' => $route->id, 'task_id' => $taskId, 'waste_weight_kg' => 4.5,
        ])->assertOk();
        $this->postJson("/api/bins/{$bin->id}/collect", [
            'route_id' => $route->id, 'task_id' => $taskId, 'waste_weight_kg' => 4.5,
        ])->assertStatus(409);

        $this->patchJson("/api/collector/tasks/{$missedTaskId}/status", ['status' => 'missed'])->assertOk();
        $this->patchJson("/api/collector/tasks/{$missedTaskId}/status", ['status' => 'in_progress'])->assertUnprocessable();
        $this->postJson("/api/bins/{$missedBin->id}/collect", [
            'route_id' => $route->id, 'task_id' => $missedTaskId,
        ])->assertStatus(409);
        $this->assertDatabaseMissing('collections', ['task_id' => $missedTaskId]);
    }

    public function test_bin_deletion_preserves_history_and_does_not_reuse_codes(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $zone = $this->makeZone();
        Sanctum::actingAs($admin);
        $payload = ['zone_id' => $zone->id, 'location_description' => 'Market', 'waste_type' => 'general'];
        $first = $this->postJson('/api/bins', $payload)->assertCreated()->json('data');
        $this->deleteJson("/api/bins/{$first['id']}")->assertOk();
        $this->assertSoftDeleted('waste_bins', ['id' => $first['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bin.deleted', 'entity_id' => $first['id']]);

        $second = $this->postJson('/api/bins', $payload)->assertCreated()->json('data');
        $this->assertNotSame($first['bin_code'], $second['bin_code']);
        $route = CollectionRoute::create(['name' => 'History route', 'frequency' => 'daily', 'status' => 'active']);
        Collection::create([
            'bin_id' => $second['id'], 'collector_id' => $collector->id, 'route_id' => $route->id,
            'waste_type' => 'general', 'collected_at' => now(), 'collection_day' => today()->toDateString(),
        ]);
        $this->deleteJson("/api/bins/{$second['id']}")->assertUnprocessable();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'bin.deleted', 'entity_id' => $second['id']]);
        $this->putJson("/api/bins/{$second['id']}", ['status' => 'inactive'])->assertOk();
        $this->assertDatabaseHas('waste_bins', ['id' => $second['id'], 'status' => 'inactive', 'deleted_at' => null]);
        $this->assertDatabaseHas('collections', ['bin_id' => $second['id']]);
    }

    public function test_bin_fill_status_changes_at_eighty_five_and_stays_full_at_one_hundred(): void
    {
        $admin = $this->makeUser('admin');
        $bin = $this->makeBin($this->makeZone(), ['fill_level' => 0]);
        Sanctum::actingAs($admin);
        foreach ([[84, 'active'], [85, 'full'], [100, 'full'], [84, 'active']] as [$level, $status]) {
            $this->patchJson("/api/bins/{$bin->id}/fill-level", ['fill_level' => $level])
                ->assertOk()->assertJsonPath('data.status', $status);
        }
        $this->assertSame(1, Notification::where('user_id', $admin->id)->where('type', 'bin_full')->count());
    }

    public function test_device_readings_are_authenticated_deduplicated_and_recorded(): void
    {
        $admin = $this->makeUser('admin');
        $bin = $this->makeBin($this->makeZone(), ['is_smart' => true]);
        Sanctum::actingAs($admin);
        $token = $this->postJson("/api/bins/{$bin->id}/device-token")
            ->assertCreated()->json('data.token');
        $rotatedToken = $this->postJson("/api/bins/{$bin->id}/device-token")
            ->assertCreated()->json('data.token');

        $this->patchJson('/api/devices/fill-level', ['fill_level' => 101, 'reading_id' => 'bad-1'], [
            'Authorization' => "Bearer {$rotatedToken}",
        ])->assertUnprocessable();
        $this->patchJson('/api/devices/fill-level', ['fill_level' => 80, 'reading_id' => 'old-token'], [
            'Authorization' => "Bearer {$token}",
        ])->assertUnauthorized();
        $this->patchJson('/api/devices/fill-level', ['fill_level' => 80, 'reading_id' => 'sensor-001'], [
            'Authorization' => "Bearer {$rotatedToken}",
        ])->assertOk()->assertJsonPath('duplicate', false);
        $this->patchJson('/api/devices/fill-level', ['fill_level' => 10, 'reading_id' => 'sensor-001'], [
            'Authorization' => "Bearer {$rotatedToken}",
        ])->assertOk()->assertJsonPath('duplicate', true);

        $this->assertDatabaseHas('waste_bins', ['id' => $bin->id, 'fill_level' => 80]);
        $this->assertDatabaseCount('device_readings', 1);
        $this->assertDatabaseHas('devices', ['bin_id' => $bin->id, 'device_code' => $bin->bin_code.'-SENSOR']);
        $this->getJson('/api/devices')->assertOk()->assertJsonPath('data.0.connection_status', 'online');
        $this->getJson("/api/bins/{$bin->id}/device-readings")->assertOk()->assertJsonPath('data.0.reading_id', 'sensor-001');
    }

    public function test_vehicle_history_records_service_and_assignment_changes(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $route = CollectionRoute::create(['name' => 'Fleet route', 'status' => 'active']);
        Sanctum::actingAs($admin);
        $vehicle = $this->postJson('/api/vehicles', [
            'plate_number' => 'KW-HISTORY-1', 'vehicle_type' => 'truck', 'capacity_liters' => 5000,
            'assigned_route_id' => $route->id, 'assigned_collector_id' => $collector->id,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/vehicles/{$vehicle}/maintenance", [
            'serviced_on' => today()->toDateString(), 'service_type' => 'Oil change',
            'description' => 'Oil and filter replaced', 'odometer_km' => 12000, 'cost_etb' => 1500,
            'next_service_on' => today()->addMonths(3)->toDateString(),
        ])->assertCreated();
        $this->putJson("/api/vehicles/{$vehicle}", [
            'assigned_route_id' => null, 'assigned_collector_id' => null,
        ])->assertOk();
        $this->getJson("/api/vehicles/{$vehicle}/history")->assertOk()
            ->assertJsonCount(1, 'maintenance')->assertJsonCount(2, 'assignments');
        $this->deleteJson("/api/vehicles/{$vehicle}")->assertStatus(409);
        // DATE columns can be persisted with a time component on SQLite; compare by date.
        $this->assertTrue(
            DB::table('vehicles')->where('id', $vehicle)
                ->whereDate('last_maintenance_date', today()->toDateString())->exists(),
            'The maintenance record must keep its service date after the assignment change.',
        );
    }

    public function test_disposal_report_compares_weights_in_date_range_and_preserves_center_history(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone());
        $collection = Collection::create([
            'bin_id' => $bin->id, 'collector_id' => $collector->id, 'waste_type' => 'general',
            'waste_weight_kg' => 10, 'collected_at' => now(), 'collection_day' => today()->toDateString(),
        ]);
        Sanctum::actingAs($admin);
        $center = $this->postJson('/api/disposal-centers', [
            'name' => 'Main center', 'code' => 'MAIN', 'address' => 'Market',
        ])->assertCreated()->json('data.id');
        WasteTransfer::create([
            'collection_id' => $collection->id, 'disposal_center_id' => $center, 'collector_id' => $collector->id,
            'weight_kg' => 12, 'collection_weight_kg' => 10, 'delivered_at' => now(),
        ]);
        $date = today()->toDateString();
        $this->getJson("/api/waste-transfers/weight-comparison?from={$date}&to={$date}")->assertOk()
            ->assertJsonPath('data.transfer_count', 1)->assertJsonPath('data.difference_kg', 2);
        $this->getJson('/api/waste-transfers?to='.today()->subDay()->toDateString())->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/disposal-centers/{$center}")->assertStatus(409);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'disposal_center.deleted', 'entity_id' => $center]);
    }

    public function test_collectors_can_record_each_owned_collection_at_an_active_disposal_center_once(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $otherCollector = $this->makeUser('collector');
        $zone = $this->makeZone();
        $bin = $this->makeBin($zone);
        $collection = Collection::create([
            'bin_id' => $bin->id, 'collector_id' => $collector->id, 'waste_type' => 'general',
            'waste_weight_kg' => 12.5, 'collected_at' => now(), 'collection_day' => today()->toDateString(),
        ]);
        $otherCollection = Collection::create([
            'bin_id' => $bin->id, 'collector_id' => $otherCollector->id, 'waste_type' => 'general',
            'waste_weight_kg' => 8, 'collected_at' => now(), 'collection_day' => today()->toDateString(),
        ]);

        Sanctum::actingAs($admin);
        $center = $this->postJson('/api/disposal-centers', [
            'name' => 'Kombolcha Transfer Station', 'code' => 'KTS-01', 'address' => 'Industrial area',
            'zone_id' => $zone->id, 'capacity_tons' => 0.01,
        ])->assertCreated()->json('data.id');
        $inactiveCenter = $this->postJson('/api/disposal-centers', [
            'name' => 'Inactive Station', 'code' => 'KTS-02', 'address' => 'Old site',
            'zone_id' => $zone->id, 'capacity_tons' => 2, 'status' => 'inactive',
        ])->assertCreated()->json('data.id');
        Sanctum::actingAs($collector);
        $this->getJson('/api/collector/eligible-collections')->assertOk()->assertJsonPath('data.0.id', $collection->id);
        $payload = ['collection_id' => $collection->id, 'disposal_center_id' => $center, 'weight_kg' => 14.0];
        $this->postJson('/api/collector/transfers', array_merge($payload, ['weight_kg' => 0]))->assertUnprocessable()->assertJsonValidationErrors('weight_kg');
        $this->postJson('/api/collector/transfers', array_merge($payload, ['weight_kg' => -1]))->assertUnprocessable()->assertJsonValidationErrors('weight_kg');
        $this->postJson('/api/collector/transfers', array_merge($payload, ['disposal_center_id' => $inactiveCenter]))->assertUnprocessable();
        $this->postJson('/api/collector/transfers', $payload)->assertStatus(409)
            ->assertJsonPath('code', 'disposal_center_capacity_exceeded');
        $this->assertDatabaseCount('waste_transfers', 0);
        $transfer = $this->postJson('/api/collector/transfers', $payload + ['confirm_over_capacity' => true])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('waste_transfers', [
            'id' => $transfer, 'collection_id' => $collection->id,
            'disposal_center_id' => $center, 'collector_id' => $collector->id,
            'collection_weight_kg' => 12.5, 'weight_difference_kg' => 1.5,
            'weight_difference_percent' => 12, 'has_weight_discrepancy' => true,
        ]);
        $this->postJson('/api/collector/transfers', $payload + ['confirm_over_capacity' => true])->assertStatus(409);
        $this->postJson('/api/collector/transfers', [
            'collection_id' => $otherCollection->id, 'disposal_center_id' => $center, 'weight_kg' => 8,
        ])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/waste-transfers')->assertOk()->assertJsonCount(1, 'data');
        $centers = $this->getJson('/api/disposal-centers')->assertOk()->json('data');
        // The listing includes inactive centers (so they can be re-enabled); target the created one.
        $metrics = collect($centers)->firstWhere('id', $center);
        $this->assertNotNull($metrics, 'The created disposal center must appear in the admin listing.');
        $this->assertSame(14, (int) $metrics['total_waste_received_kg']);
        $this->assertSame(0, (int) $metrics['remaining_capacity_tons']);
        $this->assertSame('exceeded', $metrics['capacity_status']);
        $this->deleteJson("/api/disposal-centers/{$center}")->assertStatus(409);
        $this->putJson("/api/disposal-centers/{$center}", ['status' => 'inactive'])->assertOk();
        Sanctum::actingAs($collector);
        $this->getJson('/api/disposal-centers')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'waste_transfer.delivered', 'entity_id' => $transfer]);
    }

    public function test_collector_can_collect_only_assigned_route_bins_and_duplicate_is_rejected(): void
    {
        $collector = $this->makeUser('collector');
        $zone = $this->makeZone();
        $assignedBin = $this->makeBin($zone);
        $unassignedBin = $this->makeBin($zone);
        $damagedBin = $this->makeBin($zone, ['status' => 'damaged']);
        $route = CollectionRoute::create([
            'name' => 'Collector route',
            'assigned_collector_id' => $collector->id,
            'frequency' => 'daily',
            'status' => 'active',
        ]);
        $route->bins()->attach($assignedBin->id, ['sequence' => 1]);
        $route->bins()->attach($damagedBin->id, ['sequence' => 2]);
        $anotherCollector = $this->makeUser('collector');
        $otherRoute = CollectionRoute::create([
            'name' => 'Other collector route',
            'assigned_collector_id' => $anotherCollector->id,
            'frequency' => 'daily',
            'status' => 'active',
        ]);
        $otherRoute->bins()->attach($assignedBin->id, ['sequence' => 1]);
        Sanctum::actingAs($collector);

        $this->postJson("/api/bins/{$unassignedBin->id}/collect")->assertForbidden();
        $this->postJson("/api/bins/{$damagedBin->id}/collect", ['route_id' => $route->id])->assertUnprocessable();
        $this->postJson("/api/bins/{$assignedBin->id}/collect", ['route_id' => $otherRoute->id])->assertForbidden();
        $this->postJson("/api/bins/{$assignedBin->id}/collect")->assertOk();
        $this->postJson("/api/bins/{$assignedBin->id}/collect")->assertStatus(409);

        $this->assertDatabaseCount('collections', 1);
    }

    public function test_notifications_are_limited_to_the_authenticated_user(): void
    {
        $owner = $this->makeUser('citizen');
        $other = $this->makeUser('citizen');
        $owned = Notification::send($owner->id, 'Owned', 'Private message');
        $private = Notification::send($other->id, 'Private', 'Not for owner');
        Sanctum::actingAs($owner);

        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/notifications/{$private->id}/read")->assertForbidden();
        $this->patchJson("/api/notifications/{$owned->id}/read")->assertOk();
    }

    public function test_bin_with_collection_history_cannot_be_deleted(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $bin = $this->makeBin($this->makeZone());
        Collection::create([
            'bin_id' => $bin->id,
            'collector_id' => $collector->id,
            'fill_level_at_collection' => 90,
            'waste_type' => 'general',
            'collected_at' => now(),
        ]);
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/bins/{$bin->id}")->assertStatus(422);
        $this->assertDatabaseHas('waste_bins', ['id' => $bin->id]);
    }

    public function test_admin_dashboard_returns_database_aggregates(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $zone = $this->makeZone();
        $this->makeBin($zone, ['fill_level' => 95]);
        $this->makeBin($zone, ['fill_level' => 25]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/dashboard/admin')
            ->assertOk()
            ->assertJsonPath('stats.total_bins', 2)
            ->assertJsonPath('stats.full_bins', 1)
            ->assertJsonPath('stats.active_collectors', 1);
    }

    public function test_invalid_report_and_bin_payloads_are_rejected(): void
    {
        Sanctum::actingAs($this->makeUser('citizen'));
        $this->postJson('/api/reports', [
            'issue_type' => 'invalid-type',
            'location_description' => '',
            'description' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors(['issue_type', 'location_description', 'description']);

        Sanctum::actingAs($this->makeUser('admin'));
        $this->postJson('/api/bins', [
            'zone_id' => 999,
            'location_description' => 'Bad coordinates',
            'latitude' => 120,
            'longitude' => 500,
            'waste_type' => 'unknown',
        ])->assertUnprocessable()->assertJsonValidationErrors(['zone_id', 'latitude', 'longitude', 'waste_type']);
    }

    private function makeUser(string $role): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'first_name' => ucfirst($role),
            'last_name' => "Test{$sequence}",
            'email' => "{$role}.{$sequence}@example.test",
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ]);
    }

    private function makeZone(): Zone
    {
        static $sequence = 0;
        $sequence++;

        return Zone::create([
            'name' => "Test Zone {$sequence}",
            'code' => "TEST-{$sequence}",
            'status' => 'active',
        ]);
    }

    private function makeBin(Zone $zone, array $overrides = []): WasteBin
    {
        static $sequence = 0;
        $sequence++;

        return WasteBin::create(array_merge([
            'bin_code' => "TEST-BIN-{$sequence}",
            'zone_id' => $zone->id,
            'location_description' => 'Test location',
            'waste_type' => 'general',
            'capacity_liters' => 240,
            'fill_level' => 50,
            'status' => 'active',
        ], $overrides));
    }
}
