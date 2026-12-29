<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Report;
use App\Models\ReportUpdate;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Covers: citizen zone ownership on bin detail, the active-account guard on every
 * authenticated route, stale-state protection in the report workflow, and private photos.
 *
 * Note on concurrency: PHPUnit runs in one process, so true parallel requests cannot be
 * produced here. Instead the stale-state tests flip the row in the database *after* the
 * controller's route-bound model was loaded and *before* the locked re-read; the endpoints
 * must then act on the locked, current row and refuse the transition.
 */
class ReportSecurityAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Report::flushEventListeners();
        parent::tearDown();
    }

    // ── Bin detail: citizen zone ownership ─────────────────────────────

    public function test_citizen_cannot_view_a_bin_outside_their_zone(): void
    {
        $home = $this->makeZone('HOME');
        $other = $this->makeZone('OTHER');
        $citizen = $this->makeUser('citizen', ['zone_id' => $home->id]);
        $ownBin = $this->makeBin($home);
        $foreignBin = $this->makeBin($other);

        Sanctum::actingAs($citizen);

        $this->getJson("/api/bins/{$ownBin->id}")->assertOk();
        $this->getJson("/api/bins/{$foreignBin->id}")->assertForbidden();
    }

    public function test_citizen_without_a_zone_cannot_view_any_bin(): void
    {
        $bin = $this->makeBin($this->makeZone('ANY'));
        Sanctum::actingAs($this->makeUser('citizen'));

        $this->getJson("/api/bins/{$bin->id}")->assertForbidden();
    }

    public function test_admin_can_view_bins_in_any_zone(): void
    {
        $bin = $this->makeBin($this->makeZone('ADM'));
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson("/api/bins/{$bin->id}")->assertOk();
    }

    // ── Active-account guard on the whole authenticated group ──────────

    public function test_non_active_accounts_are_refused_on_routes_without_a_role_middleware(): void
    {
        foreach (['pending', 'suspended', 'inactive'] as $status) {
            $user = $this->makeUser('citizen', ['status' => $status]);
            $token = $user->createToken('swk_token')->plainTextToken;
            $headers = ['Authorization' => "Bearer {$token}"];

            // /auth/me, /bins and /notifications declare no role middleware.
            $this->getJson('/api/auth/me', $headers)->assertForbidden();
            $this->getJson('/api/bins', $headers)->assertForbidden();
            $this->getJson('/api/notifications', $headers)->assertForbidden();
        }
    }

    public function test_active_accounts_still_reach_those_routes(): void
    {
        $token = $this->makeUser('citizen', ['zone_id' => $this->makeZone('ACT')->id])
            ->createToken('swk_token')->plainTextToken;

        $this->getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])->assertOk();
    }

    // ── Report workflow: decisions are made on the locked row ──────────

    public function test_resolve_refuses_a_report_that_was_resolved_after_it_was_loaded(): void
    {
        [$admin, $citizen, $report] = $this->reportFixture();
        $this->flipStatusAfterFirstLoad($report, 'resolved');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Fixed'])
            ->assertUnprocessable();

        $this->assertNoWorkflowSideEffects($report, $citizen);
    }

    public function test_reject_refuses_a_report_that_was_resolved_after_it_was_loaded(): void
    {
        [$admin, $citizen, $report] = $this->reportFixture();
        $this->flipStatusAfterFirstLoad($report, 'resolved');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/reject", ['rejection_reason' => 'Duplicate'])
            ->assertUnprocessable();

        $this->assertNoWorkflowSideEffects($report, $citizen);
    }

    public function test_assign_refuses_a_report_that_was_rejected_after_it_was_loaded(): void
    {
        [$admin, $citizen, $report] = $this->reportFixture();
        $collector = $this->makeUser('collector');
        $this->flipStatusAfterFirstLoad($report, 'rejected');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/assign", ['collector_id' => $collector->id])
            ->assertUnprocessable();

        $this->assertNoWorkflowSideEffects($report, $citizen);
        $this->assertDatabaseMissing('notifications', ['user_id' => $collector->id]);
        $this->assertNull(DB::table('reports')->where('id', $report->id)->value('assigned_to'));
    }

    public function test_collector_assignment_is_rechecked_on_the_locked_row(): void
    {
        [, , $report] = $this->reportFixture();
        $collector = $this->makeUser('collector');
        $report->update(['assigned_to' => $collector->id, 'status' => 'in_progress']);

        // The collector is un-assigned after model binding but before the locked re-read.
        $armed = true;
        Report::retrieved(function (Report $loaded) use ($report, &$armed) {
            if (! $armed || $loaded->id !== $report->id) {
                return;
            }
            $armed = false;
            DB::table('reports')->where('id', $report->id)->update(['assigned_to' => null]);
        });

        Sanctum::actingAs($collector);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Done'])
            ->assertForbidden();

        $this->assertSame('in_progress', DB::table('reports')->where('id', $report->id)->value('status'));
        $this->assertDatabaseCount('report_updates', 0);
    }

    public function test_a_second_resolve_after_a_successful_one_is_rejected_and_logged_once(): void
    {
        [$admin, $citizen, $report] = $this->reportFixture();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Collected'])->assertOk();
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Collected again'])->assertUnprocessable();

        $this->assertSame(1, ReportUpdate::where('report_id', $report->id)->count());
        $this->assertSame(1, Notification::where('user_id', $citizen->id)->count());
    }

    public function test_two_distinct_administrators_resolving_one_report_create_one_history_entry(): void
    {
        [$firstAdmin, $citizen, $report] = $this->reportFixture();
        $secondAdmin = $this->makeUser('admin');

        Sanctum::actingAs($firstAdmin);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Resolved'])->assertOk();

        Sanctum::actingAs($secondAdmin);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Resolved again'])->assertUnprocessable();

        $this->assertSame(1, ReportUpdate::where('report_id', $report->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'Report')->where('entity_id', $report->id)->count());
        $this->assertSame(1, Notification::where('user_id', $citizen->id)->count());
    }

    public function test_resolve_reject_race_uses_the_winning_locked_status_without_duplicate_side_effects(): void
    {
        [$admin, $citizen, $report] = $this->reportFixture();
        // Represents the competing resolve committing after the reject request loaded its model.
        $this->flipStatusAfterFirstLoad($report, 'resolved');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/reject", ['rejection_reason' => 'Duplicate'])->assertUnprocessable();

        $this->assertSame('resolved', DB::table('reports')->where('id', $report->id)->value('status'));
        $this->assertNoWorkflowSideEffects($report, $citizen);
    }

    public function test_collector_cannot_process_a_report_whose_status_changed_after_opening(): void
    {
        [, $citizen, $report] = $this->reportFixture();
        $collector = $this->makeUser('collector');
        $report->update(['assigned_to' => $collector->id, 'status' => 'in_progress']);
        $this->flipStatusAfterFirstLoad($report, 'resolved');

        Sanctum::actingAs($collector);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Collected'])->assertUnprocessable();

        $this->assertSame('resolved', DB::table('reports')->where('id', $report->id)->value('status'));
        $this->assertDatabaseCount('report_updates', 0);
        $this->assertDatabaseMissing('notifications', ['user_id' => $citizen->id]);
    }

    // ── Private report photos ──────────────────────────────────────────

    public function test_report_photos_are_private_randomly_named_and_served_only_to_authorised_users(): void
    {
        $this->requireGd();
        Storage::fake('local');
        Storage::fake('public');

        $owner = $this->makeCitizenWithZone();
        $stranger = $this->makeUser('citizen');
        $admin = $this->makeUser('admin');

        Sanctum::actingAs($owner);
        $response = $this->post('/api/reports', [
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Market entrance',
            'description' => 'Bin is overflowing.',
            'photo' => UploadedFile::fake()->image('my-private-name.jpg', 120, 90),
        ], ['Accept' => 'application/json'])->assertCreated();

        // The storage path is never exposed; a boolean is.
        $response->assertJsonPath('data.has_photo', true);
        $this->assertArrayNotHasKey('photo_path', $response->json('data'));

        $path = Report::firstOrFail()->photo_path;
        $this->assertMatchesRegularExpression('#^reports/[0-9a-f-]{36}\.jpg$#', $path);
        $this->assertStringNotContainsString('my-private-name', $path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertNotFalse(getimagesizefromstring(Storage::disk('local')->get($path)), 'stored file must be a valid image');

        $reportId = Report::firstOrFail()->id;

        Sanctum::actingAs($owner);
        $this->get("/api/reports/{$reportId}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        Sanctum::actingAs($admin);
        $this->get("/api/reports/{$reportId}/photo")->assertOk();

        Sanctum::actingAs($stranger);
        $this->getJson("/api/reports/{$reportId}/photo")->assertForbidden();
    }

    public function test_photo_endpoint_requires_authentication_and_reports_without_photo_return_404(): void
    {
        [, $citizen, $report] = $this->reportFixture();

        $this->getJson("/api/reports/{$report->id}/photo")->assertUnauthorized();

        Sanctum::actingAs($citizen);
        $this->getJson("/api/reports/{$report->id}/photo")->assertNotFound();
    }

    public function test_non_image_uploads_are_rejected(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->makeCitizenWithZone());

        $this->post('/api/reports', [
            'issue_type' => 'other',
            'location_description' => 'Somewhere',
            'description' => 'Not a picture.',
            'photo' => UploadedFile::fake()->createWithContent('payload.jpg', '<?php echo 1;'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_oversized_uploads_are_rejected(): void
    {
        $this->requireGd();
        Storage::fake('local');
        Sanctum::actingAs($this->makeCitizenWithZone());

        $this->post('/api/reports', [
            'issue_type' => 'other',
            'location_description' => 'Somewhere',
            'description' => 'Too big.',
            'photo' => UploadedFile::fake()->image('big.jpg', 100, 100)->size(6000), // KB > 5 MB limit
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');
    }

    public function test_photos_with_oversized_dimensions_are_rejected_before_decoding(): void
    {
        $this->requireGd();
        Storage::fake('local');
        Sanctum::actingAs($this->makeCitizenWithZone());

        $this->post('/api/reports', [
            'issue_type' => 'other',
            'location_description' => 'Somewhere',
            'description' => 'Huge dimensions.',
            'photo' => UploadedFile::fake()->image('wide.jpg', 5000, 50),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_privatize_command_moves_legacy_public_photos_to_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [, , $report] = $this->reportFixture();
        Storage::disk('public')->put('reports/legacy.jpg', 'legacy-bytes');
        $report->update(['photo_path' => 'reports/legacy.jpg']);

        // A dry run changes nothing.
        $this->artisan('reports:privatize-photos --dry-run')->assertSuccessful();
        Storage::disk('public')->assertExists('reports/legacy.jpg');
        Storage::disk('local')->assertMissing('reports/legacy.jpg');

        $this->artisan('reports:privatize-photos')->assertSuccessful();
        Storage::disk('public')->assertMissing('reports/legacy.jpg');
        Storage::disk('local')->assertExists('reports/legacy.jpg');
        $this->assertSame('legacy-bytes', Storage::disk('local')->get('reports/legacy.jpg'));
    }

    // ── helpers ────────────────────────────────────────────────────────

    /** @return array{0: User, 1: User, 2: Report} */
    private function reportFixture(): array
    {
        $admin = $this->makeUser('admin');
        $citizen = $this->makeUser('citizen');
        $report = Report::create([
            'citizen_id' => $citizen->id,
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Market entrance',
            'description' => 'The bin is overflowing.',
            'status' => 'pending',
        ]);

        return [$admin, $citizen, $report];
    }

    /**
     * Simulate another request winning the race: right after the route-bound model is
     * hydrated (still "pending" in memory) the database row is moved to $status.
     */
    private function flipStatusAfterFirstLoad(Report $report, string $status): void
    {
        $armed = true;
        Report::retrieved(function (Report $loaded) use ($report, $status, &$armed) {
            if (! $armed || $loaded->id !== $report->id || ! in_array($loaded->status, ['pending', 'in_progress'], true)) {
                return;
            }
            $armed = false;
            DB::table('reports')->where('id', $report->id)->update(['status' => $status]);
        });
    }

    private function assertNoWorkflowSideEffects(Report $report, User $citizen): void
    {
        $this->assertDatabaseCount('report_updates', 0);
        $this->assertDatabaseMissing('notifications', ['user_id' => $citizen->id]);
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Report', 'entity_id' => $report->id]);
    }

    private function requireGd(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('The GD extension is required to build fake images.');
        }
    }

    private function makeCitizenWithZone(): User
    {
        static $sequence = 0;
        $sequence++;

        return $this->makeUser('citizen', ['zone_id' => $this->makeZone("CZ-{$sequence}")->id]);
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create(array_merge([
            'first_name' => ucfirst($role),
            'last_name' => "Security{$sequence}",
            'email' => "security.{$role}.{$sequence}@example.test",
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
            'bin_code' => "SEC-BIN-{$sequence}",
            'zone_id' => $zone->id,
            'location_description' => 'Test location',
            'waste_type' => 'general',
            'capacity_liters' => 240,
            'fill_level' => 50,
            'status' => 'active',
        ]);
    }
}
