<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for defects found during the code review:
 * token revocation on suspension, self-lockout, email case, public zone list,
 * vehicle list shape, dashboard date validation, report history access, device timestamps.
 */
class RegressionFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspending_a_user_revokes_their_existing_api_tokens(): void
    {
        $admin = $this->makeUser('admin');
        $collector = $this->makeUser('collector');
        $collectorToken = $collector->createToken('swk_token')->plainTextToken;
        $adminToken = $admin->createToken('admin-test')->plainTextToken;
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $collector->id]);

        $this->putJson("/api/users/{$collector->id}", ['status' => 'suspended'], [
            'Authorization' => "Bearer {$adminToken}",
        ])->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $collector->id]);
        $this->getJson('/api/auth/me', ['Authorization' => "Bearer {$collectorToken}"])->assertUnauthorized();
    }

    public function test_administrator_cannot_suspend_their_own_account(): void
    {
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$admin->id}", ['status' => 'suspended'])->assertUnprocessable();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'active']);
    }

    public function test_emails_are_stored_lowercase_so_login_works_regardless_of_case(): void
    {
        $admin = $this->makeUser('admin');
        // A real bearer token (not Sanctum::actingAs) keeps the default guard intact for the login call below.
        $adminToken = $admin->createToken('swk_token')->plainTextToken;

        $this->postJson('/api/users', [
            'first_name' => 'Case',
            'last_name' => 'Tester',
            'email' => 'Mixed.Case@Example.Test',
            'role' => 'collector',
            'password' => 'CorrectPass123',
        ], ['Authorization' => "Bearer {$adminToken}"])->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'mixed.case@example.test']);

        $this->postJson('/api/auth/login', [
            'email' => 'MIXED.CASE@example.test',
            'password' => 'CorrectPass123',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_public_zone_list_hides_inactive_zones_but_administrators_see_them(): void
    {
        $admin = $this->makeUser('admin');
        Zone::create(['name' => 'Active Zone', 'code' => 'ACT-1', 'status' => 'active']);
        Zone::create(['name' => 'Dormant Zone', 'code' => 'DOR-1', 'status' => 'inactive']);

        // Guest (registration form) — active only.
        $this->getJson('/api/zones')->assertOk()->assertJsonCount(1, 'data');

        // Administrator with a bearer token on the same public route — everything.
        $token = $admin->createToken('swk_token')->plainTextToken;
        $this->withToken($token)->getJson('/api/zones')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_vehicle_list_is_a_top_level_paginator(): void
    {
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);

        $this->postJson('/api/vehicles', [
            'plate_number' => 'ZW-001', 'vehicle_type' => 'truck', 'capacity_liters' => 4000,
        ])->assertCreated();

        // The admin UI reads response.data as the array of vehicles.
        $this->getJson('/api/vehicles')
            ->assertOk()
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('data.0.plate_number', 'ZW-001');
    }

    public function test_admin_dashboard_rejects_malformed_dates_instead_of_failing_with_500(): void
    {
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson('/api/dashboard/admin?from=not-a-date')->assertUnprocessable();
        $this->getJson('/api/dashboard/admin?from=2026-03-10&to=2026-03-01')->assertUnprocessable();
    }

    public function test_report_history_is_limited_to_the_owner_assignee_and_admins(): void
    {
        $owner = $this->makeUser('citizen');
        $stranger = $this->makeUser('citizen');
        $admin = $this->makeUser('admin');
        $report = Report::create([
            'citizen_id' => $owner->id,
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Market entrance',
            'description' => 'The bin is overflowing.',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($stranger);
        $this->getJson("/api/reports/{$report->id}/updates")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->getJson("/api/reports/{$report->id}/updates")->assertOk()->assertJsonStructure(['data']);

        Sanctum::actingAs($admin);
        $this->getJson("/api/reports/{$report->id}/updates")->assertOk();
    }

    public function test_device_reading_accepts_an_iso8601_utc_timestamp(): void
    {
        $admin = $this->makeUser('admin');
        $zone = Zone::create(['name' => 'Sensor Zone', 'code' => 'SEN-1', 'status' => 'active']);
        $bin = WasteBin::create([
            'bin_code' => 'SENSOR-BIN-1',
            'zone_id' => $zone->id,
            'location_description' => 'Test location',
            'waste_type' => 'general',
            'capacity_liters' => 240,
            'fill_level' => 10,
            'status' => 'active',
            'is_smart' => true,
        ]);

        Sanctum::actingAs($admin);
        $token = $this->postJson("/api/bins/{$bin->id}/device-token")->assertCreated()->json('data.token');

        $this->patchJson('/api/devices/fill-level', [
            'fill_level' => 40,
            'reading_id' => 'iso-001',
            'reported_at' => '2026-11-26T08:30:00Z',
        ], ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('duplicate', false);

        $this->assertDatabaseHas('device_readings', ['reading_id' => 'iso-001', 'fill_level' => 40]);
        // Stored as a plain DATETIME string in the app timezone (no "T"/"Z", which MySQL rejects).
        $expected = Carbon::parse('2026-11-26T08:30:00Z')->setTimezone(config('app.timezone'))->toDateTimeString();
        $this->assertDatabaseHas('device_readings', ['reading_id' => 'iso-001', 'reported_at' => $expected]);
        $this->getJson('/api/devices')->assertOk()
            ->assertJsonPath('data.0.health_status', 'healthy')
            ->assertJsonPath('data.0.latest_reading.reading_id', 'iso-001')
            ->assertJsonPath('data.0.latest_reading.fill_level', 40)
            ->assertJsonPath('data.0.readings_last_24h', 1)
            ->assertJsonPath('data.0.readings_last_7d', 1);
    }

    public function test_registration_validates_ethiopian_phone_numbers_server_side(): void
    {
        $zone = Zone::create(['name' => 'Phone Zone', 'code' => 'PHN-1', 'status' => 'active']);
        $base = [
            'first_name' => 'Phone', 'last_name' => 'Tester',
            'password' => 'CorrectPass123', 'password_confirmation' => 'CorrectPass123',
            'zone_id' => $zone->id,
        ];

        $this->postJson('/api/auth/register', $base + ['email' => 'bad.phone@example.test', 'phone' => 'abc-123'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');

        // Spaces/dashes are normalised before validation and storage.
        $this->postJson('/api/auth/register', $base + ['email' => 'good.phone@example.test', 'phone' => '+251 911-000 001'])
            ->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'good.phone@example.test', 'phone' => '+251911000001']);
    }

    public function test_inactive_account_with_an_unexpired_token_is_refused_on_role_routes(): void
    {
        $admin = $this->makeUser('admin');
        $token = $admin->createToken('swk_token')->plainTextToken;

        // Simulate a status change that did not go through the token-revoking endpoints.
        User::whereKey($admin->id)->update(['status' => 'suspended']);

        $this->getJson('/api/users', ['Authorization' => "Bearer {$token}"])->assertForbidden();
    }

    public function test_citizen_dashboard_only_lists_bins_from_the_citizens_own_zone(): void
    {
        $home = Zone::create(['name' => 'Home Zone', 'code' => 'HZ-1', 'status' => 'active']);
        $other = Zone::create(['name' => 'Other Zone', 'code' => 'OZ-1', 'status' => 'active']);
        foreach ([[$home, 'HZ-BIN'], [$other, 'OZ-BIN']] as [$zone, $code]) {
            WasteBin::create([
                'bin_code' => $code, 'zone_id' => $zone->id, 'location_description' => 'Somewhere',
                'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 70, 'status' => 'active',
            ]);
        }

        $citizen = $this->makeUser('citizen');
        $citizen->update(['zone_id' => $home->id]);
        Sanctum::actingAs($citizen);
        $this->getJson('/api/dashboard/citizen')->assertOk()
            ->assertJsonCount(1, 'nearby_bins')
            ->assertJsonPath('nearby_bins.0.bin_code', 'HZ-BIN');

        // A citizen without a zone sees no bins (same rule as GET /api/bins).
        $citizen->update(['zone_id' => null]);
        Sanctum::actingAs($citizen->fresh()); // fresh instance: the loaded `zone` relation must not be reused
        $this->getJson('/api/dashboard/citizen')->assertOk()->assertJsonCount(0, 'nearby_bins');
    }

    private function makeUser(string $role): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'first_name' => ucfirst($role),
            'last_name' => "Regression{$sequence}",
            'email' => "regression.{$role}.{$sequence}@example.test",
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ]);
    }
}
