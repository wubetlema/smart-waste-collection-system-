<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportWorkflowTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_reassignment_records_history_and_notifies_the_previous_collector(): void
    {
        $admin = $this->makeUser('admin', 'admin@example.test');
        $citizen = $this->makeUser('citizen', 'citizen@example.test');
        $first = $this->makeUser('collector', 'first@example.test');
        $second = $this->makeUser('collector', 'second@example.test');
        $report = Report::create([
            'citizen_id' => $citizen->id, 'issue_type' => 'overflowing_bin',
            'location_description' => 'Market', 'description' => 'Full bin', 'status' => 'pending',
        ]);
        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/assign", ['collector_id' => $first->id])->assertOk();
        $this->patchJson("/api/reports/{$report->id}/assign", ['collector_id' => $second->id])->assertOk();
        $this->patchJson("/api/reports/{$report->id}/assign", ['collector_id' => $second->id])->assertOk();
        $this->assertDatabaseHas('report_assignments', [
            'report_id' => $report->id, 'previous_collector_id' => $first->id, 'collector_id' => $second->id,
        ]);
        $this->assertDatabaseCount('report_assignments', 2);
        $this->assertDatabaseHas('notifications', ['user_id' => $first->id, 'title' => 'Report reassigned']);
        $this->getJson("/api/reports/{$report->id}/assignments")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_mail_queue_failure_does_not_undo_report_resolution(): void
    {
        $admin = $this->makeUser('admin', 'admin@example.test');
        $citizen = $this->makeUser('citizen', 'citizen@example.test');
        $report = Report::create([
            'citizen_id' => $citizen->id, 'issue_type' => 'overflowing_bin',
            'location_description' => 'Market', 'description' => 'Full bin', 'status' => 'pending',
        ]);
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Mail queue unavailable'));
        Sanctum::actingAs($admin);
        $this->patchJson("/api/reports/{$report->id}/resolve", ['resolution_notes' => 'Bin emptied.'])->assertOk();
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'resolved']);
        $this->assertDatabaseHas('report_updates', ['report_id' => $report->id, 'new_status' => 'resolved']);
    }

    public function test_citizen_report_history_filters_by_priority_and_date(): void
    {
        $citizen = $this->makeUser('citizen', 'citizen@example.test');
        $other = $this->makeUser('citizen', 'other@example.test');
        $data = [
            'citizen_id' => $citizen->id, 'issue_type' => 'overflowing_bin',
            'location_description' => 'Market', 'description' => 'Full bin', 'priority' => 'high',
        ];
        $match = Report::create($data);
        Report::create([...$data, 'priority' => 'low']);
        Report::create([...$data, 'citizen_id' => $other->id]);
        $older = Report::create($data);
        $older->forceFill(['created_at' => now()->subDays(2)])->save();
        Sanctum::actingAs($citizen);
        $this->getJson('/api/reports?'.http_build_query([
            'priority' => 'high', 'from' => today()->toDateString(), 'to' => today()->toDateString(),
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id);
    }

    public function test_resolution_commits_report_history_audit_and_notification_together(): void
    {
        $administrator = $this->makeUser('admin', 'admin@example.test');
        $citizen = $this->makeUser('citizen', 'citizen@example.test');
        $report = Report::create([
            'citizen_id' => $citizen->id,
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Market entrance',
            'description' => 'The bin is overflowing.',
            'status' => 'pending',
        ]);
        Sanctum::actingAs($administrator);

        $this->patchJson("/api/reports/{$report->id}/resolve", [
            'resolution_notes' => 'The bin was emptied and the area cleaned.',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseHas('reports', [
            'id' => $report->id,
            'status' => 'resolved',
            'resolution_notes' => 'The bin was emptied and the area cleaned.',
        ]);
        $this->assertDatabaseHas('report_updates', [
            'report_id' => $report->id,
            'old_status' => 'pending',
            'new_status' => 'resolved',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'report.resolved',
            'entity_id' => $report->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $citizen->id,
            'type' => 'report_update',
        ]);
    }

    public function test_resolution_rolls_back_status_history_and_audit_when_notification_write_fails(): void
    {
        $administrator = $this->makeUser('admin', 'admin@example.test');
        $citizen = $this->makeUser('citizen', 'citizen@example.test');
        $report = Report::create([
            'citizen_id' => $citizen->id,
            'issue_type' => 'overflowing_bin',
            'location_description' => 'Market entrance',
            'description' => 'The bin is overflowing.',
            'status' => 'pending',
        ]);
        Schema::drop('notifications');
        Sanctum::actingAs($administrator);

        $this->patchJson("/api/reports/{$report->id}/resolve", [
            'resolution_notes' => 'The bin was emptied.',
        ])->assertServerError()->assertHeader('X-Request-ID');

        $this->assertDatabaseHas('reports', [
            'id' => $report->id,
            'status' => 'pending',
            'resolution_notes' => null,
        ]);
        $this->assertDatabaseCount('report_updates', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    private function makeUser(string $role, string $email): User
    {
        return User::create([
            'first_name' => ucfirst($role),
            'last_name' => 'Test',
            'email' => $email,
            'role' => $role,
            'password' => Hash::make('CorrectPass123'),
            'status' => 'active',
        ]);
    }
}
