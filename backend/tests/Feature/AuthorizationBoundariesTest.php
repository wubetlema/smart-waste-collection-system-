<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\Notification;
use App\Models\Report;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * End-to-end authorization boundaries: one account must never observe or act on
 * another account's records through the API.
 */
class AuthorizationBoundariesTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_are_scoped_to_their_owner(): void
    {
        $owner = $this->makeUser('citizen');
        $other = $this->makeUser('citizen');
        Notification::send($owner->id, 'Owner notice', 'owner body', 'system');
        Notification::send($owner->id, 'Owner second', 'owner body', 'system');
        Notification::send($other->id, 'Other notice', 'other body', 'system');

        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/notifications')->assertOk();
        $rows = collect($response->json('data'));

        $this->assertCount(2, $rows);
        $this->assertTrue($rows->pluck('user_id')->every(fn ($id): bool => (int) $id === $owner->id));
        $this->assertSame(2, (int) $this->getJson('/api/notifications/unread-count')->json('unread_count'));
    }

    public function test_citizens_cannot_read_or_change_another_users_report(): void
    {
        $zone = Zone::create(['name' => 'Boundary zone', 'code' => 'BND', 'status' => 'active']);
        $owner = $this->makeUser('citizen', ['zone_id' => $zone->id]);
        $stranger = $this->makeUser('citizen', ['zone_id' => $zone->id]);
        $report = Report::create([
            'citizen_id' => $owner->id,
            'zone_id' => $zone->id,
            'issue_type' => 'other',
            'location_description' => 'Boundary road',
            'description' => 'Boundary report',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($stranger);

        $this->getJson("/api/reports/{$report->id}")->assertForbidden();
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Nope'])
            ->assertForbidden();
        $this->assertSame('pending', $report->fresh()->status);
        $this->assertDatabaseCount('report_updates', 0);
    }

    public function test_collector_history_contains_only_the_requesting_collectors_records(): void
    {
        $zone = Zone::create(['name' => 'History zone', 'code' => 'HB', 'status' => 'active']);
        $first = $this->makeUser('collector');
        $second = $this->makeUser('collector');
        $firstBin = WasteBin::create([
            'bin_code' => 'HB-FIRST', 'zone_id' => $zone->id, 'location_description' => 'First',
            'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 10, 'status' => 'active',
        ]);
        $secondBin = WasteBin::create([
            'bin_code' => 'HB-SECOND', 'zone_id' => $zone->id, 'location_description' => 'Second',
            'waste_type' => 'general', 'capacity_liters' => 240, 'fill_level' => 10, 'status' => 'active',
        ]);
        $route = CollectionRoute::create(['name' => 'Boundary route', 'status' => 'active']);
        foreach ([[$first, $firstBin], [$second, $secondBin]] as [$collector, $bin]) {
            Collection::create([
                'bin_id' => $bin->id, 'collector_id' => $collector->id, 'route_id' => $route->id,
                'waste_type' => 'general', 'waste_weight_kg' => 3, 'collected_at' => now(), 'collection_day' => today(),
            ]);
        }

        Sanctum::actingAs($second);

        $response = $this->getJson('/api/collector/history?per_page=100')->assertOk();

        $this->assertSame(1, (int) $response->json('total'));
        $this->assertSame('HB-SECOND', $response->json('data.0.bin.bin_code'));
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create(array_merge([
            'first_name' => ucfirst($role),
            'last_name' => "Boundary{$sequence}",
            'email' => "boundary.{$role}.{$sequence}@example.test",
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ], $overrides));
    }
}
