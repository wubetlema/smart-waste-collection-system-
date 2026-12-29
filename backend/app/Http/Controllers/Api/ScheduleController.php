<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ScheduleChanged as ScheduleChangedMail;
use App\Models\AuditLog;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Zone;
use App\Services\MailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class ScheduleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Schedule::with(['route:id,name,assigned_collector_id,start_time,frequency', 'route.collector:id,first_name,last_name', 'zone:id,name']);

        // Administrators manage every schedule (including switched-off ones); everyone else sees active ones only.
        if ($request->user()?->role !== 'admin') {
            $query->where('is_active', true);
        }

        if ($request->user()?->role === 'citizen') {
            $query->where('zone_id', $request->user()->zone_id ?? 0);
        }

        return response()->json(['data' => $query->orderBy('day_of_week')->orderBy('pickup_time')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $schedule = Schedule::create($this->validated($request));
        AuditLog::record('schedule.created', $schedule, "Created a {$schedule->day_of_week} pickup schedule.", [], $schedule->only([
            'route_id', 'zone_id', 'day_of_week', 'pickup_time', 'is_active',
        ]));
        // is_active is omitted from the payload when the database default (true) applies, so treat null as active.
        if ($schedule->is_active ?? true) {
            $this->notifyZone($schedule->zone_id, $schedule, 'New pickup schedule', 'A pickup is now scheduled for your zone on '.$this->describe($schedule).'.');
        }

        return response()->json(['message' => 'Schedule created.', 'data' => $schedule->load(['route', 'zone'])], 201);
    }

    public function update(Request $request, Schedule $schedule): JsonResponse
    {
        $data = $this->validated($request, true);
        $oldValues = $schedule->only(array_keys($data));
        $schedule->update($data);
        AuditLog::record('schedule.updated', $schedule, "Updated pickup schedule {$schedule->id}.", $oldValues, $schedule->only(array_keys($data)));
        if ($schedule->wasChanged(['zone_id', 'day_of_week', 'pickup_time', 'is_active'])) {
            if ($schedule->wasChanged('zone_id') && ! empty($oldValues['zone_id'])) {
                $this->notifyZone((int) $oldValues['zone_id'], $schedule, 'Pickup schedule changed', 'A pickup schedule was removed from your zone.');
            }
            $this->notifyZone(
                $schedule->zone_id,
                $schedule,
                'Pickup schedule changed',
                $schedule->is_active
                    ? 'Your zone\'s pickup is now on '.$this->describe($schedule).'.'
                    : 'The pickup on '.$this->describe($schedule).' has been switched off for your zone.',
            );
        }

        return response()->json(['message' => 'Schedule updated.', 'data' => $schedule->fresh()->load(['route', 'zone'])]);
    }

    public function destroy(Schedule $schedule): JsonResponse
    {
        AuditLog::record('schedule.deleted', $schedule, "Deleted pickup schedule {$schedule->id}.", $schedule->only([
            'route_id', 'zone_id', 'day_of_week', 'pickup_time', 'is_active',
        ]));
        $schedule->delete();
        if ($schedule->is_active) {
            $this->notifyZone($schedule->zone_id, $schedule, 'Pickup schedule removed', 'The pickup on '.$this->describe($schedule).' has been removed for your zone.');
        }

        return response()->json(['message' => 'Schedule deleted.']);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'route_id' => [$required, 'integer', Rule::exists('collection_routes', 'id')->whereNull('deleted_at')],
            'zone_id' => [$required, 'integer', 'exists:zones,id'],
            'day_of_week' => [$required, 'in:monday,tuesday,wednesday,thursday,friday,saturday,sunday'],
            'pickup_time' => [$required, 'date_format:H:i'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /** "Monday at 08:30" */
    private function describe(Schedule $schedule): string
    {
        return ucfirst((string) $schedule->day_of_week).' at '.substr((string) $schedule->pickup_time, 0, 5);
    }

    /**
     * Tell the active citizens of a zone about a schedule change (type "schedule_change").
     * Inserted in chunks; a notification failure must never undo or block the schedule change itself.
     * Also queues an email to each citizen so they are informed even when offline.
     */
    private function notifyZone(?int $zoneId, Schedule $schedule, string $title, string $message): void
    {
        if (! $zoneId) {
            return;
        }

        $zoneName = Zone::find($zoneId)?->name ?? 'your zone';

        try {
            User::query()
                ->where('role', 'citizen')
                ->where('status', 'active')
                ->where('zone_id', $zoneId)
                ->chunkById(500, function ($citizens) use ($schedule, $title, $message, $zoneName): void {
                    // In-app notifications (bulk insert)
                    DB::table('notifications')->insert($citizens->map(fn (User $citizen) => [
                        'user_id' => $citizen->id,
                        'title' => $title,
                        'message' => $message,
                        'type' => 'schedule_change',
                        'entity_type' => 'Schedule',
                        'entity_id' => $schedule->id,
                    ])->all());

                    // Email notifications (queued per recipient)
                    if (MailService::isConfigured()) {
                        $recipients = $citizens->map(fn (User $citizen): array => [
                            'email' => $citizen->email,
                            'name' => $citizen->full_name,
                        ])->all();

                        MailService::queueMany($recipients, new ScheduleChangedMail($schedule, $title, $message, $zoneName));
                    }
                });
        } catch (Throwable $error) {
            Log::warning('Schedule change notifications could not be created.', [
                'schedule_id' => $schedule->id,
                'error' => $error->getMessage(),
            ]);
        }
    }
}
