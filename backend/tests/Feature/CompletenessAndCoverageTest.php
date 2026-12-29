<?php

namespace Tests\Feature;

use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Self-service account features, schedule-change notifications, mail-failure handling,
 * housekeeping, and smoke/behaviour tests for endpoints that previously had no coverage.
 */
class CompletenessAndCoverageTest extends TestCase
{
    use RefreshDatabase;

    // ── Own profile ────────────────────────────────────────────────────

    public function test_user_can_update_own_name_and_phone_but_not_role_zone_or_status(): void
    {
        $zone = $this->makeZone('PRO');
        $other = $this->makeZone('OTH');
        $user = $this->makeUser('citizen', ['zone_id' => $zone->id]);
        Sanctum::actingAs($user);

        $this->putJson('/api/auth/profile', [
            'first_name' => 'Abel',
            'last_name' => 'Tesfaye',
            'phone' => '+251 911-000 111',
            'role' => 'admin',
            'zone_id' => $other->id,
            'status' => 'suspended',
        ])->assertOk()
            ->assertJsonPath('user.first_name', 'Abel')
            ->assertJsonPath('user.phone', '+251911000111');

        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'first_name' => 'Abel', 'phone' => '+251911000111',
            'role' => 'citizen', 'zone_id' => $zone->id, 'status' => 'active',
        ]);
    }

    public function test_profile_update_rejects_an_invalid_phone_and_blank_names(): void
    {
        Sanctum::actingAs($this->makeUser('citizen'));

        $this->putJson('/api/auth/profile', ['phone' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->putJson('/api/auth/profile', ['first_name' => ''])->assertUnprocessable()->assertJsonValidationErrors('first_name');
    }

    // ── Change password ────────────────────────────────────────────────

    public function test_changing_the_password_keeps_the_current_token_and_revokes_the_others(): void
    {
        $user = $this->makeUser('citizen');
        $current = $user->createToken('current');
        $other = $user->createToken('other');

        $this->putJson('/api/auth/password', [
            'current_password' => 'CorrectPass123',
            'password' => 'BrandNewPass456',
            'password_confirmation' => 'BrandNewPass456',
        ], ['Authorization' => 'Bearer '.$current->plainTextToken])->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $current->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);
        $this->assertTrue(Hash::check('BrandNewPass456', $user->fresh()->password));

        // The new password works for signing in; the old one no longer does.
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'BrandNewPass456'])->assertOk();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'CorrectPass123'])->assertUnprocessable();
    }

    public function test_password_change_requires_the_correct_current_password_and_a_new_one(): void
    {
        // Each validation phase uses its own account: the route is throttled per user, and
        // consecutive attempts on one account would trip the limiter instead of returning 422.
        $user = $this->makeUser('citizen');
        $headersFor = fn (): array => ['Authorization' => 'Bearer '.$this->makeUser('citizen')->createToken('t')->plainTextToken];

        $this->putJson('/api/auth/password', [
            'current_password' => 'WrongPass123',
            'password' => 'BrandNewPass456',
            'password_confirmation' => 'BrandNewPass456',
        ], $headersFor())->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/auth/password', [
            'current_password' => 'CorrectPass123',
            'password' => 'CorrectPass123',
            'password_confirmation' => 'CorrectPass123',
        ], $headersFor())->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/auth/password', [
            'current_password' => 'CorrectPass123',
            'password' => 'BrandNewPass456',
            'password_confirmation' => 'Different789',
        ], $headersFor())->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('CorrectPass123', $user->fresh()->password));
    }

    public function test_logout_revokes_the_token_that_was_used(): void
    {
        $user = $this->makeUser('citizen');
        $token = $user->createToken('t')->plainTextToken;

        $this->postJson('/api/auth/logout', [], ['Authorization' => "Bearer {$token}"])->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        $this->getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
    }

    public function test_expired_api_token_is_rejected(): void
    {
        $user = $this->makeUser('citizen');
        $token = $user->createToken('expired', ['*'], now()->subMinute())->plainTextToken;

        $this->getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
    }

    // ── Schedules ──────────────────────────────────────────────────────

    public function test_schedule_changes_notify_only_active_citizens_of_that_zone(): void
    {
        $zone = $this->makeZone('SCH');
        $elsewhere = $this->makeZone('ELS');
        $residents = [
            $this->makeUser('citizen', ['zone_id' => $zone->id]),
            $this->makeUser('citizen', ['zone_id' => $zone->id]),
        ];
        $notResidents = [
            $this->makeUser('citizen', ['zone_id' => $zone->id, 'status' => 'pending']),
            $this->makeUser('citizen', ['zone_id' => $zone->id, 'status' => 'suspended']),
            $this->makeUser('citizen', ['zone_id' => $elsewhere->id]),
        ];
        $route = $this->makeRoute($this->makeUser('collector'));
        Sanctum::actingAs($this->makeUser('admin'));
        $notifications = fn () => DB::table('notifications')->where('type', 'schedule_change')->count();

        $id = $this->postJson('/api/schedules', [
            'route_id' => $route->id, 'zone_id' => $zone->id, 'day_of_week' => 'monday', 'pickup_time' => '08:30',
        ])->assertCreated()->json('data.id');
        $this->assertSame(2, $notifications());
        foreach ($residents as $citizen) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $citizen->id, 'type' => 'schedule_change', 'entity_type' => 'Schedule', 'entity_id' => $id,
            ]);
        }
        foreach ($notResidents as $citizen) {
            $this->assertDatabaseMissing('notifications', ['user_id' => $citizen->id]);
        }

        // A real change notifies again; re-sending identical values does not.
        $this->putJson("/api/schedules/{$id}", ['pickup_time' => '09:00'])->assertOk();
        $this->assertSame(4, $notifications());
        $this->putJson("/api/schedules/{$id}", ['is_active' => true])->assertOk();
        $this->assertSame(4, $notifications());

        $this->deleteJson("/api/schedules/{$id}")->assertOk();
        $this->assertSame(6, $notifications());
    }

    public function test_administrators_see_inactive_schedules_but_citizens_do_not(): void
    {
        $zone = $this->makeZone('SCH');
        $citizen = $this->makeUser('citizen', ['zone_id' => $zone->id]);
        $route = $this->makeRoute($this->makeUser('collector'));

        Sanctum::actingAs($this->makeUser('admin'));
        $this->postJson('/api/schedules', [
            'route_id' => $route->id, 'zone_id' => $zone->id, 'day_of_week' => 'friday', 'pickup_time' => '07:00', 'is_active' => false,
        ])->assertCreated();
        $this->getJson('/api/schedules')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($citizen);
        $this->getJson('/api/schedules')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_schedules_cannot_reference_a_deleted_route(): void
    {
        $zone = $this->makeZone('SCH');
        $route = $this->makeRoute($this->makeUser('collector'));
        $route->delete();
        Sanctum::actingAs($this->makeUser('admin'));

        $this->postJson('/api/schedules', [
            'route_id' => $route->id, 'zone_id' => $zone->id, 'day_of_week' => 'monday', 'pickup_time' => '08:30',
        ])->assertUnprocessable()->assertJsonValidationErrors('route_id');
    }

    // ── Mail failures must not break or leak anything ──────────────────

    public function test_forgot_password_responds_identically_when_mail_delivery_fails(): void
    {
        $user = $this->makeUser('citizen');
        Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('smtp is down'));

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertExactJson(['message' => 'If an active account matches that address, a reset link has been sent.']);
    }

    public function test_forgot_password_responds_identically_for_unknown_addresses(): void
    {
        Mail::shouldReceive('raw')->never();

        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.test'])
            ->assertOk()
            ->assertExactJson(['message' => 'If an active account matches that address, a reset link has been sent.']);
    }

    public function test_contact_form_reports_503_when_mail_delivery_fails_and_200_when_it_works(): void
    {
        config(['mail.contact_address' => 'inbox@example.test', 'mail.default' => 'smtp']);
        $payload = ['name' => 'Visitor', 'email' => 'visitor@example.test', 'subject' => 'Hello', 'message' => 'A question.'];

        Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('smtp is down'));
        $this->postJson('/api/contact', $payload)->assertStatus(503);

        Mail::shouldReceive('raw')->once()->andReturnNull();
        $this->postJson('/api/contact', $payload)->assertOk();
    }

    // ── Housekeeping ───────────────────────────────────────────────────

    public function test_token_housekeeping_is_scheduled(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('sanctum:prune-expired')
            ->expectsOutputToContain('auth:clear-resets')
            ->assertSuccessful();
    }

    public function test_public_stats_are_available_without_signing_in(): void
    {
        $this->getJson('/api/stats')->assertOk()
            ->assertJsonStructure(['total_bins', 'active_collectors', 'registered_citizens', 'zones_covered']);
    }

    public function test_public_stats_count_current_database_records_with_the_documented_status_rules(): void
    {
        $activeZone = $this->makeZone('PUB');
        $this->makeZone('OFF')->update(['status' => 'inactive']);

        $this->makeBin($activeZone); // active bins are counted
        $this->makeBin($activeZone)->update(['status' => 'full']); // full bins are counted
        $this->makeBin($activeZone)->update(['status' => 'damaged']); // damaged bins are counted
        $this->makeBin($activeZone)->update(['status' => 'inactive']); // inactive bins are excluded
        $this->makeBin($activeZone)->delete(); // soft-deleted bins are excluded

        $this->makeUser('collector');
        $this->makeUser('collector', ['status' => 'suspended']);
        $this->makeUser('citizen');
        $this->makeUser('citizen', ['status' => 'pending']);

        $this->getJson('/api/stats')->assertOk()->assertExactJson([
            'total_bins' => 3,
            'active_collectors' => 1,
            'registered_citizens' => 1,
            'zones_covered' => 1,
        ]);
    }

    // ── Collector dashboard progress ───────────────────────────────────

    public function test_collector_progress_is_measured_against_the_route(): void
    {
        $zone = $this->makeZone('DSH');
        $collector = $this->makeUser('collector');
        [$first, $second, $third] = [$this->makeBin($zone), $this->makeBin($zone), $this->makeBin($zone)];
        $route = $this->makeRoute($collector, [$first, $second, $third]);

        Sanctum::actingAs($collector);
        $this->postJson("/api/bins/{$first->id}/collect", ['route_id' => $route->id])->assertSuccessful();

        $dashboard = $this->getJson('/api/dashboard/collector')->assertOk();
        $this->assertSame(1, $dashboard->json('today_collections'));
        $this->assertSame(2, $dashboard->json('remaining_today'));
        $this->assertSame(3, $dashboard->json('stats.route_bins'));

        // The collected bin leaves the route: that collection must no longer count towards the route's progress.
        $route->bins()->detach($first->id);
        $dashboard = $this->getJson('/api/dashboard/collector')->assertOk();
        $this->assertSame(2, $dashboard->json('remaining_today'));
        $this->assertEquals(0, $dashboard->json('stats.today_progress_pct'));
    }

    public function test_collector_dashboard_returns_all_of_the_collectors_active_routes(): void
    {
        $zone = $this->makeZone('MR');
        $collector = $this->makeUser('collector');
        $first = $this->makeRoute($collector, [$this->makeBin($zone)]);
        $second = $this->makeRoute($collector, [$this->makeBin($zone)]);
        Sanctum::actingAs($collector);

        $this->getJson('/api/dashboard/collector')->assertOk()
            ->assertJsonPath('route.id', $first->id)
            ->assertJsonCount(2, 'routes')
            ->assertJsonPath('routes.0.id', $first->id)
            ->assertJsonPath('routes.1.id', $second->id);
    }

    public function test_admin_dashboard_flags_overdue_tasks_without_changing_their_status(): void
    {
        $zone = $this->makeZone('OD');
        $collector = $this->makeUser('collector');
        $overdueBin = $this->makeBin($zone);
        $futureBin = $this->makeBin($zone);
        $route = $this->makeRoute($collector, [$overdueBin, $futureBin]);
        $overdue = CollectionTask::create([
            'route_id' => $route->id, 'bin_id' => $overdueBin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->subDay()->toDateString(), 'status' => 'assigned',
        ]);
        CollectionTask::create([
            'route_id' => $route->id, 'bin_id' => $futureBin->id, 'collector_id' => $collector->id,
            'scheduled_date' => today()->addDay()->toDateString(), 'status' => 'assigned',
        ]);
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson('/api/dashboard/admin')->assertOk()
            ->assertJsonPath('stats.overdue_tasks', 1)
            ->assertJsonCount(1, 'overdue_tasks')
            ->assertJsonPath('overdue_tasks.0.task_id', $overdue->id);
        $this->assertDatabaseHas('collection_tasks', ['id' => $overdue->id, 'status' => 'assigned']);
    }

    // ── Bins ───────────────────────────────────────────────────────────

    public function test_admin_can_edit_a_bin_and_update_its_fill_level(): void
    {
        $bin = $this->makeBin($this->makeZone('BIN'));
        Sanctum::actingAs($this->makeUser('admin'));

        $this->putJson("/api/bins/{$bin->id}", ['location_description' => 'Moved next to the school', 'capacity_liters' => 300])
            ->assertOk()->assertJsonPath('data.location_description', 'Moved next to the school');

        $this->patchJson("/api/bins/{$bin->id}/fill-level", ['fill_level' => 95])
            ->assertOk()->assertJsonPath('data.status', 'full');

        $this->putJson("/api/bins/{$bin->id}", ['status' => 'active'])->assertUnprocessable();
    }

    // ── Tasks / vehicles / routes / zones / users / settings ───────────

    public function test_admin_can_list_and_delete_collection_tasks(): void
    {
        $zone = $this->makeZone('TSK');
        $collector = $this->makeUser('collector');
        $bin = $this->makeBin($zone);
        $route = $this->makeRoute($collector, [$bin]);
        Sanctum::actingAs($this->makeUser('admin'));

        $id = $this->postJson('/api/tasks', [
            'route_id' => $route->id, 'bin_id' => $bin->id, 'collector_id' => $collector->id,
            'scheduled_date' => now()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/tasks')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->deleteJson("/api/tasks/{$id}")->assertOk();
        $this->assertNull(CollectionTask::find($id));
    }

    public function test_admin_can_delete_a_vehicle(): void
    {
        Sanctum::actingAs($this->makeUser('admin'));
        $id = $this->postJson('/api/vehicles', [
            'plate_number' => 'DEL-001', 'vehicle_type' => 'truck', 'capacity_liters' => 3000,
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/vehicles/{$id}")->assertOk();
        $this->assertNull(Vehicle::find($id));
    }

    public function test_admin_can_view_and_delete_a_route_and_the_row_is_only_soft_deleted(): void
    {
        $route = $this->makeRoute($this->makeUser('collector'), [$this->makeBin($this->makeZone('RTE'))]);
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson("/api/routes/{$route->id}")->assertOk()->assertJsonPath('data.id', $route->id);
        $this->deleteJson("/api/routes/{$route->id}")->assertOk();

        $this->assertNull(CollectionRoute::find($route->id));
        $this->assertNotNull(CollectionRoute::withTrashed()->find($route->id));
    }

    public function test_admin_can_update_a_zone_view_a_user_and_read_settings(): void
    {
        $zone = $this->makeZone('ZUP');
        $citizen = $this->makeUser('citizen', ['zone_id' => $zone->id]);
        Sanctum::actingAs($this->makeUser('admin'));

        $this->putJson("/api/zones/{$zone->id}", ['name' => 'Renamed Zone'])->assertOk();
        $this->assertDatabaseHas('zones', ['id' => $zone->id, 'name' => 'Renamed Zone']);

        $this->getJson("/api/users/{$citizen->id}")->assertOk()->assertJsonPath('data.id', $citizen->id);
        $this->getJson('/api/settings')->assertOk()->assertJsonStructure(['data']);
    }

    public function test_deactivating_a_user_revokes_tokens_and_an_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $collector->createToken('t');
        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$collector->id}/deactivate")->assertOk();
        $this->assertDatabaseHas('users', ['id' => $collector->id, 'status' => 'inactive']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $collector->id]);

        $this->patchJson("/api/users/{$admin->id}/deactivate")->assertUnprocessable();
    }

    // ── Notifications and collector lists ──────────────────────────────

    public function test_notification_counter_and_mark_all_read(): void
    {
        $user = $this->makeUser('citizen');
        foreach (['First', 'Second'] as $title) {
            DB::table('notifications')->insert([
                'user_id' => $user->id, 'title' => $title, 'message' => 'Body', 'type' => 'system',
            ]);
        }
        Sanctum::actingAs($user);

        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 2);
        $this->postJson('/api/notifications/mark-all-read')->assertOk();
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 0);
    }

    public function test_collector_can_list_their_transfers_and_assigned_reports(): void
    {
        Sanctum::actingAs($this->makeUser('collector'));

        $this->getJson('/api/collector/transfers')->assertOk()->assertJsonStructure(['data']);
        $this->getJson('/api/collector/reports')->assertOk()->assertJsonStructure(['data']);
    }

    // ── helpers ────────────────────────────────────────────────────────

    /** @param  array<int, WasteBin>  $bins */
    private function makeRoute(User $collector, array $bins = [], string $status = 'active'): CollectionRoute
    {
        static $sequence = 0;
        $sequence++;

        $route = CollectionRoute::create([
            'name' => "Coverage route {$sequence}",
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
            'last_name' => "Coverage{$sequence}",
            'email' => "coverage.{$role}.{$sequence}@example.test",
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ], $overrides));
    }

    private function makeZone(string $code): Zone
    {
        return Zone::create(['name' => "Zone {$code}", 'code' => $code, 'status' => 'active']);
    }

    private function makeBin(Zone $zone): WasteBin
    {
        static $sequence = 0;
        $sequence++;

        return WasteBin::create([
            'bin_code' => "COV-BIN-{$sequence}",
            'zone_id' => $zone->id,
            'location_description' => 'Test location',
            'waste_type' => 'general',
            'capacity_liters' => 240,
            'fill_level' => 50,
            'status' => 'active',
        ]);
    }
}
