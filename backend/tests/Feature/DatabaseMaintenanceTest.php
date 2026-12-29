<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Retention policies (notifications, audit logs) and the query/retention index
 * set that the reporting endpoints and prune commands depend on.
 */
class DatabaseMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    // ── Notification retention ────────────────────────────────────────

    public function test_notification_prune_deletes_only_rows_past_their_retention_windows(): void
    {
        $userId = $this->makeUser('citizen')->id;
        $old = now()->subDays(400)->startOfDay()->toDateTimeString();
        $midAge = now()->subDays(100)->startOfDay()->toDateTimeString();
        $recent = now()->subDays(10)->startOfDay()->toDateTimeString();

        $rows = [
            ['read_at' => now()->subDays(400), 'created_at' => $old],      // read + old → deleted
            ['read_at' => null, 'created_at' => $old],                     // unread + very old → deleted
            ['read_at' => null, 'created_at' => $midAge],                  // unread within the unread window → kept
            ['read_at' => now()->subDays(100), 'created_at' => $midAge],   // read, past the read window → deleted
            ['read_at' => now()->subDays(10), 'created_at' => $recent],    // recent read → kept
            ['read_at' => null, 'created_at' => $recent],                  // recent unread → kept
        ];
        foreach ($rows as $row) {
            DB::table('notifications')->insert([
                'user_id' => $userId,
                'title' => 'Retention probe',
                'message' => 'probe',
                'type' => 'system',
                'read_at' => $row['read_at']?->toDateTimeString(),
                'created_at' => $row['created_at'],
            ]);
        }

        $exit = Artisan::call('notifications:prune', ['--read-days' => 90, '--unread-days' => 365]);
        $this->assertSame(0, $exit, (string) Artisan::output());

        $this->assertSame(3, DB::table('notifications')->where('user_id', $userId)->count());
        $this->assertSame(
            2,
            DB::table('notifications')->whereNull('read_at')->where('user_id', $userId)->count(),
            'Only the unread notification beyond the unread window may be gone; both within-window unread rows stay.',
        );
    }

    public function test_notification_prune_dry_run_deletes_nothing(): void
    {
        $userId = $this->makeUser('citizen')->id;

        DB::table('notifications')->insert([
            'user_id' => $userId,
            'title' => 'Retention probe',
            'message' => 'probe',
            'type' => 'system',
            'read_at' => now()->subDays(400)->toDateTimeString(),
            'created_at' => now()->subDays(400)->startOfDay()->toDateTimeString(),
        ]);

        Artisan::call('notifications:prune', ['--read-days' => 90, '--dry-run' => true]);

        $this->assertDatabaseHas('notifications', ['user_id' => $userId]);
    }

    // ── Audit-log retention ───────────────────────────────────────────

    public function test_audit_prune_deletes_rows_past_the_retention_window_and_keeps_recent_ones(): void
    {
        $userId = $this->makeUser('admin')->id;
        $beyondWindow = now()->subDays(3 * 365)->startOfDay()->toDateTimeString();
        $withinWindow = now()->subDays(30)->startOfDay()->toDateTimeString();

        foreach ([$beyondWindow, $withinWindow] as $createdAt) {
            DB::table('audit_logs')->insert([
                'user_id' => $userId,
                'action' => 'probe.action',
                'entity_type' => 'Probe',
                'entity_id' => null,
                'description' => 'retention probe',
                'created_at' => $createdAt,
            ]);
        }

        $exit = Artisan::call('audit:prune', ['--days' => 730]);
        $this->assertSame(0, $exit, (string) Artisan::output());

        $this->assertSame(1, DB::table('audit_logs')->where('user_id', $userId)->count());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $userId, 'action' => 'probe.action']);
    }

    public function test_audit_prune_dry_run_deletes_nothing(): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => null,
            'action' => 'probe.action',
            'entity_type' => 'Probe',
            'created_at' => now()->subDays(3 * 365)->startOfDay()->toDateTimeString(),
        ]);

        Artisan::call('audit:prune', ['--days' => 730, '--dry-run' => true]);

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'probe.action')->count());
    }

    // ── Index coverage ────────────────────────────────────────────────

    public function test_users_and_bins_carry_their_search_and_filter_indexes(): void
    {
        $this->assertIndexCovers('users', ['email']);
        $this->assertIndexCovers('users', ['role']);
        $this->assertIndexCovers('users', ['status']);
        $this->assertIndexCovers('users', ['role', 'status']);
        $this->assertIndexCovers('users', ['zone_id']);

        $this->assertIndexCovers('waste_bins', ['zone_id']);
        $this->assertIndexCovers('waste_bins', ['status']);
        $this->assertIndexCovers('waste_bins', ['fill_level']);
        $this->assertIndexCovers('waste_bins', ['zone_id', 'status']);
    }

    public function test_collections_and_tasks_carry_their_composite_indexes(): void
    {
        $this->assertIndexCovers('collections', ['collector_id', 'collected_at']);
        $this->assertIndexCovers('collections', ['bin_id', 'collected_at']);
        $this->assertIndexCovers('collections', ['collection_day']);
        $this->assertIndexCovers('collections', ['bin_id', 'collector_id', 'collection_day']);

        $this->assertIndexCovers('collection_tasks', ['collector_id', 'scheduled_date']);
        $this->assertIndexCovers('collection_tasks', ['status']);
        $this->assertIndexCovers('collection_tasks', ['status', 'scheduled_date']);
    }

    public function test_reports_notifications_audit_devices_and_transfers_carry_their_indexes(): void
    {
        $this->assertIndexCovers('reports', ['status']);
        $this->assertIndexCovers('reports', ['citizen_id']);
        $this->assertIndexCovers('reports', ['assigned_to', 'status']);
        $this->assertIndexCovers('reports', ['status', 'created_at']);

        $this->assertIndexCovers('notifications', ['user_id', 'read_at']);
        $this->assertIndexCovers('notifications', ['created_at']);

        $this->assertIndexCovers('audit_logs', ['user_id', 'created_at']);
        $this->assertIndexCovers('audit_logs', ['created_at']);

        $this->assertIndexCovers('devices', ['api_token']);
        $this->assertIndexCovers('device_readings', ['device_id', 'reading_id']);
        $this->assertIndexCovers('device_readings', ['device_id', 'received_at']);
        $this->assertIndexCovers('device_readings', ['device_id', 'reported_at']);

        $this->assertIndexCovers('waste_transfers', ['disposal_center_id', 'delivered_at']);
        $this->assertIndexCovers('waste_transfers', ['collector_id', 'delivered_at']);
        $this->assertIndexCovers('waste_transfers', ['delivered_at']);
    }

    // ── Helpers ───────────────────────────────────────────────────────

    /**
     * Assert that some index on the table starts with the given columns, in order.
     *
     * @param  list<string>  $columns
     */
    private function assertIndexCovers(string $table, array $columns): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Index introspection assertions are implemented for the SQLite test schema only.');
        }

        foreach (DB::select("PRAGMA index_list('{$table}')") ?: [] as $index) {
            $indexed = array_map(
                static fn (object $column): string => (string) $column->name,
                DB::select("PRAGMA index_info('{$index->name}')"),
            );
            if (array_slice($indexed, 0, count($columns)) === array_values($columns)) {
                $this->addToAssertionCount(1);

                return;
            }
        }

        $this->fail("No index on `{$table}` covers the leading columns [".implode(', ', $columns).'].');
    }

    private function makeUser(string $role): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'first_name' => ucfirst($role),
            'last_name' => "Maintenance{$sequence}",
            'email' => "maintenance.{$role}.{$sequence}@example.test",
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ]);
    }
}
