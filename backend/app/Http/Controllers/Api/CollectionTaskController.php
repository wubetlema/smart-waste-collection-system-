<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\MissedCollection;
use App\Models\AuditLog;
use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\Notification;
use App\Models\User;
use App\Models\WasteBin;
use App\Services\MailService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CollectionTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'collector_id' => ['nullable', 'integer'],
            'route_id' => ['nullable', 'integer'],
            'scheduled_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:assigned,pending,in_progress,completed,missed,cancelled'],
        ]);
        $query = CollectionTask::with([
            'route:id,name', 'bin:id,bin_code,location_description', 'collector:id,first_name,last_name',
        ]);

        foreach (['collector_id', 'route_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('scheduled_date')) {
            $query->whereDate('scheduled_date', $request->input('scheduled_date'));
        }

        return response()->json($query->orderBy('scheduled_date')->orderBy('scheduled_time')->paginate(100));
    }

    public function collectorIndex(Request $request): JsonResponse
    {
        $tasks = CollectionTask::where('collector_id', $request->user()->id)
            ->with(['route:id,name,status,assigned_collector_id', 'route.bins:id', 'bin:id,bin_code,location_description,fill_level,status'])
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->paginate(100);
        foreach ($tasks as $task) {
            if (in_array($task->status, ['assigned', 'pending', 'in_progress'], true)) {
                $task->setAttribute('start_blocker', $this->startBlocker($task, $request->user()));
            }
        }

        return response()->json($tasks);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // exists: would also match soft-deleted rows, so deleted routes/bins are excluded explicitly
            'route_id' => ['required', 'integer', Rule::exists('collection_routes', 'id')->whereNull('deleted_at')],
            'bin_id' => ['required', 'integer', Rule::exists('waste_bins', 'id')->whereNull('deleted_at')],
            'collector_id' => ['required', 'integer', 'exists:users,id'],
            'scheduled_date' => ['required', 'date'],
            'allow_historical' => ['sometimes', 'boolean'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $scheduledDate = Carbon::parse($data['scheduled_date'])->startOfDay();
        if ($scheduledDate->lt(today()) && ! ($data['allow_historical'] ?? false)) {
            return response()->json([
                'message' => 'Past task dates require the explicit historical-record option.',
            ], 422);
        }
        unset($data['allow_historical']);

        $route = CollectionRoute::findOrFail($data['route_id']);

        // 1. The route must be usable.
        if ($route->status !== 'active') {
            return response()->json([
                'message' => "Route \"{$route->name}\" is {$route->status}. Activate it before assigning tasks.",
            ], 422);
        }

        // 2 + 3. The collector must be active and be the one assigned to this route.
        $collector = User::whereKey($data['collector_id'])->where('role', 'collector')->where('status', 'active')->first();
        if ((int) $route->assigned_collector_id !== (int) $data['collector_id'] || ! $collector) {
            return response()->json(['message' => 'Select the active collector assigned to this route.'], 422);
        }

        // 4. The bin must belong to the route.
        if (! $route->bins()->where('waste_bins.id', $data['bin_id'])->exists()) {
            return response()->json(['message' => 'The selected bin is not assigned to this route.'], 422);
        }

        // 5. The bin must be operational (a damaged or decommissioned bin cannot be collected).
        $bin = WasteBin::findOrFail($data['bin_id']);
        if (! $bin->isOperational()) {
            return response()->json([
                'message' => "Bin {$bin->bin_code} is {$bin->status} and cannot be scheduled for collection.",
            ], 422);
        }

        // 6. One task per bin per day (the unique index below still guards against races).
        $scheduledDay = $scheduledDate->toDateString();
        if (CollectionTask::where('bin_id', $bin->id)->whereDate('scheduled_date', $scheduledDay)->exists()) {
            return response()->json(['message' => 'A task already exists for this bin on that date.'], 409);
        }

        try {
            $task = DB::transaction(function () use ($data): CollectionTask|JsonResponse {
                $route = CollectionRoute::lockForUpdate()->find($data['route_id']);
                $bin = WasteBin::lockForUpdate()->find($data['bin_id']);
                if (! $route || $route->status !== 'active'
                    || (int) $route->assigned_collector_id !== (int) $data['collector_id']
                    || ! $bin || ! $bin->isOperational()
                    || ! $route->bins()->where('waste_bins.id', $bin->id)->exists()) {
                    return response()->json(['message' => 'The route, collector, or bin changed. Refresh and assign the task again.'], 422);
                }

                return CollectionTask::create([...$data, 'status' => 'assigned']);
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'A task already exists for this bin on that date.'], 409);
        }
        if ($task instanceof JsonResponse) {
            return $task;
        }

        AuditLog::record('collection_task.created', $task, "Assigned a collection task for bin {$task->bin_id}.", [], $task->only([
            'route_id', 'bin_id', 'collector_id', 'scheduled_date', 'scheduled_time', 'status',
        ]));
        Notification::send(
            $task->collector_id,
            'Collection task assigned',
            "A collection task for bin {$task->bin_id} is scheduled for {$task->scheduled_date->toDateString()}.",
            'task_assigned',
            $task,
        );

        return response()->json(['message' => 'Collection task assigned.', 'data' => $task->load('route', 'bin', 'collector')], 201);
    }

    public function updateStatus(Request $request, CollectionTask $task): JsonResponse
    {
        if ($task->collector_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden. This task is not assigned to you.'], 403);
        }

        $data = $request->validate([
            'status' => ['required', 'in:in_progress,missed'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $result = DB::transaction(function () use ($task, $request, $data): array {
            $lockedTask = CollectionTask::lockForUpdate()->findOrFail($task->id);
            if ($lockedTask->collector_id !== $request->user()->id) {
                return ['status' => 403, 'message' => 'Forbidden. This task is not assigned to you.'];
            }

            // Make offline task-start replay safe when the server committed but
            // the browser lost the response before it queued the collection.
            if ($lockedTask->status === $data['status']) {
                return ['status' => 200, 'data' => $lockedTask];
            }

            $oldStatus = $lockedTask->status;
            $allowed = [
                'assigned' => ['in_progress', 'missed'],
                'pending' => ['in_progress', 'missed'],
                'in_progress' => ['missed'],
            ];
            if (! in_array($data['status'], $allowed[$oldStatus] ?? [], true)) {
                return ['status' => 422, 'message' => "Cannot transition task from {$oldStatus} to {$data['status']}."];
            }
            if ($data['status'] === 'missed' && Collection::where('task_id', $lockedTask->id)->exists()) {
                return ['status' => 409, 'message' => 'A task with a recorded collection cannot be marked missed.'];
            }

            // Starting work re-validates everything that was checked at assignment time: the route may have been
            // deactivated, re-assigned or deleted, or the bin damaged, since the task was created.
            // (Marking a task "missed" is always allowed.)
            if ($data['status'] === 'in_progress' && ($problem = $this->startBlocker($lockedTask, $request->user()))) {
                return ['status' => 422, 'message' => $problem];
            }

            $changes = ['status' => $data['status']];
            if ($data['status'] === 'in_progress') {
                $changes['started_at'] = now();
            }
            if (array_key_exists('notes', $data)) {
                $changes['notes'] = $data['notes'];
            }
            $lockedTask->update($changes);
            AuditLog::record('collection_task.'.$data['status'], $lockedTask,
                "Collection task status changed to {$data['status']}.", ['status' => $oldStatus], ['status' => $lockedTask->status]);

            return ['status' => 200, 'data' => $lockedTask->fresh()];
        });

        $response = response()->json($result['status'] === 200
            ? ['message' => 'Task updated.', 'data' => $result['data']]
            : ['message' => $result['message']], $result['status']);

        // After the transaction commits successfully, notify administrators about a
        // missed collection so they can follow up. Email dispatch happens outside the
        // transaction so a mail failure cannot roll back the status update.
        if ($result['status'] === 200 && isset($data['status']) && $data['status'] === 'missed') {
            $this->notifyAdminsOfMissedCollection($result['data']);
        }

        return $response;
    }

    public function reassign(Request $request, CollectionTask $task): JsonResponse
    {
        $data = $request->validate(['collector_id' => ['required', 'integer', 'exists:users,id']]);

        return DB::transaction(function () use ($task, $data): JsonResponse {
            $route = CollectionRoute::lockForUpdate()->find($task->route_id);
            $lockedTask = CollectionTask::lockForUpdate()->findOrFail($task->id);
            if ($lockedTask->isTerminal() || $lockedTask->collection()->exists()) {
                return response()->json(['message' => 'Only unfinished tasks without a collection can be reassigned.'], 422);
            }
            $collector = User::whereKey($data['collector_id'])->where('role', 'collector')->where('status', 'active')->first();
            if (! $collector || ! $route || (int) $route->assigned_collector_id !== (int) $collector->id) {
                return response()->json(['message' => 'Select the active collector currently assigned to the route.'], 422);
            }
            if ($problem = $this->startBlocker($lockedTask, $collector)) {
                return response()->json(['message' => $problem], 422);
            }
            if ((int) $lockedTask->collector_id === (int) $collector->id) {
                return response()->json(['message' => 'Task already belongs to this collector.', 'data' => $lockedTask]);
            }
            $old = $lockedTask->only(['collector_id', 'status', 'started_at']);
            $lockedTask->update(['collector_id' => $collector->id, 'status' => 'assigned', 'started_at' => null]);
            AuditLog::record('collection_task.reassigned', $lockedTask, "Reassigned collection task {$lockedTask->id}.",
                $old, $lockedTask->only(['collector_id', 'status', 'started_at']));
            Notification::send($collector->id, 'Collection task assigned',
                "A collection task for bin {$lockedTask->bin_id} was reassigned to you.", 'task_assigned', $lockedTask);

            return response()->json(['message' => 'Task reassigned.', 'data' => $lockedTask->fresh()]);
        });
    }

    /**
     * Email all active administrators about a missed collection task.
     * Called after the status-update transaction commits.
     */
    private function notifyAdminsOfMissedCollection(CollectionTask $task): void
    {
        $task->loadMissing(['bin', 'route', 'collector']);
        $recipients = User::where('role', 'admin')
            ->where('status', 'active')
            ->get(['email', 'first_name', 'last_name'])
            ->map(fn (User $admin): array => [
                'email' => $admin->email,
                'name' => $admin->full_name,
            ])->all();

        MailService::queueMany($recipients, new MissedCollection($task));
    }

    public function destroy(CollectionTask $task): JsonResponse
    {
        $deleted = DB::transaction(function () use ($task): bool {
            $lockedTask = CollectionTask::lockForUpdate()->findOrFail($task->id);
            if ($lockedTask->collection()->exists()) {
                return false;
            }
            AuditLog::record('collection_task.deleted', $lockedTask, "Deleted collection task {$lockedTask->id}.", $lockedTask->only([
                'route_id', 'bin_id', 'collector_id', 'scheduled_date', 'status',
            ]));
            $lockedTask->delete();

            return true;
        });
        if (! $deleted) {
            return response()->json(['message' => 'A task with a collection record cannot be deleted.'], 409);
        }

        return response()->json(['message' => 'Collection task deleted.']);
    }

    /** Why a collector may not start this task right now, or null when it is fine. */
    private function startBlocker(CollectionTask $task, User $collector): ?string
    {
        $task->loadMissing(['route.bins', 'bin']);
        $route = $task->route;

        if (! $route || $route->status !== 'active') {
            return 'This route is no longer active, so the task cannot be started.';
        }
        if ((int) $route->assigned_collector_id !== (int) $collector->id) {
            return 'You are no longer assigned to this route.';
        }
        if (! $route->bins->contains('id', $task->bin_id)) {
            return 'This bin is no longer part of the route.';
        }

        $bin = $task->bin;
        if (! $bin || ! $bin->isOperational()) {
            return 'This bin is not operational and cannot be collected.';
        }

        return null;
    }
}
