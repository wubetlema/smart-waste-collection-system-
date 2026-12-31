<?php

namespace Tests\Feature;

use App\Mail\AccountApproved;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class MailQueueWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_failure_retries_then_records_a_failed_job_and_can_be_retried(): void
    {
        config([
            'queue.default' => 'database',
            'mail.default' => 'failing-test',
            'mail.mailers.failing-test' => ['transport' => 'failing-test'],
        ]);
        Mail::extend('failing-test', fn () => new FailingMailTransport);
        $user = User::create([
            'first_name' => 'Queue', 'last_name' => 'Test', 'email' => 'queue@example.test',
            'role' => 'citizen', 'status' => 'active', 'password' => bcrypt('ExamplePass123'),
        ]);

        $this->assertTrue(MailService::queue($user->email, $user->full_name, new AccountApproved($user)));
        $this->assertDatabaseCount('jobs', 1);

        foreach ([1, 2] as $attempt) {
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 3, '--backoff' => 0])
                ->assertSuccessful();
            $this->assertDatabaseHas('jobs', ['attempts' => $attempt]);
            $this->assertDatabaseCount('failed_jobs', 0);
        }

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 3, '--backoff' => 0])
            ->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseHas('failed_jobs', ['queue' => 'default']);

        $failedId = DB::table('failed_jobs')->value('uuid');
        config(['mail.mailers.failing-test' => ['transport' => 'array']]);
        Mail::purge('failing-test');
        $this->artisan('queue:retry', ['id' => [$failedId]])->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('jobs', 1);

        // A retried job may not be immediately available to the first --once worker tick
        // (retry availability timing differs between SQLite and MySQL). Drain it
        // deterministically instead of assuming a single tick picks it up.
        for ($attempt = 0; $attempt < 3 && DB::table('jobs')->exists(); $attempt++) {
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 3, '--backoff' => 0])
                ->assertSuccessful();
        }
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_enqueue_failure_is_reported_to_the_caller(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Queue unavailable'));
        $user = new User(['email' => 'queue@example.test']);

        $this->assertFalse(MailService::queue($user->email, 'Queue Test', new AccountApproved($user)));
    }

    public function test_approval_persists_when_email_cannot_be_queued(): void
    {
        $admin = User::create([
            'first_name' => 'Queue', 'last_name' => 'Admin', 'email' => 'admin-queue@example.test',
            'role' => 'admin', 'status' => 'active', 'password' => bcrypt('ExamplePass123'),
        ]);
        $citizen = User::create([
            'first_name' => 'Queue', 'last_name' => 'Citizen', 'email' => 'citizen-queue@example.test',
            'role' => 'citizen', 'status' => 'pending', 'password' => bcrypt('ExamplePass123'),
        ]);
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Queue unavailable'));
        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$citizen->id}/approve")
            ->assertOk()->assertJsonPath('email_notification', 'failed');
        $this->assertDatabaseHas('users', ['id' => $citizen->id, 'status' => 'active']);
    }
}

class FailingMailTransport implements TransportInterface
{
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        throw new RuntimeException('Simulated mail delivery failure');
    }

    public function __toString(): string
    {
        return 'failing-test';
    }
}
