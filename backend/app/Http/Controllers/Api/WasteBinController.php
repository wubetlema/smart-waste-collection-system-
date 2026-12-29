<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\BinFull;
use App\Models\AuditLog;
use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WasteBin;
use App\Services\MailService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WasteBinController extends Controller
{
    /**
     * GET /api/bins
     * List bins with filters and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = WasteBin::with('zone:id,name,code');

        $request->validate([
            'status' => ['nullable', 'in:active,full,damaged,inactive'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'radius_km' => ['nullable', 'numeric', 'min:0.1', 'max:100'],
        ]);

        // Admin: all bins · collector: bins on their active routes · citizen: bins in their zone.
        $query->visibleTo($request->user());

        if ($request->filled('zone_id')) {
            $query->where('zone_id', $request->input('zone_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('waste_type')) {
            $query->where('waste_type', $request->input('waste_type'));
        }

        if ($request->boolean('full_only')) {
            $query->where('fill_level', '>=', 85);
        }

        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        if ($request->filled('latitude') && $request->filled('longitude')) {
            $latitude = (float) $request->input('latitude');
            $longitude = (float) $request->input('longitude');
            $radius = (float) $request->input('radius_km', 5);
            $latDelta = $radius / 111.0;
            $lonDelta = min(180.0, $radius / max(0.01, 111.0 * abs(cos(deg2rad($latitude)))));
            $bins = $query->whereNotNull('latitude')->whereNotNull('longitude')
                ->whereBetween('latitude', [max(-90, $latitude - $latDelta), min(90, $latitude + $latDelta)])
                ->whereBetween('longitude', [max(-180, $longitude - $lonDelta), min(180, $longitude + $lonDelta)])
                ->get()->map(function (WasteBin $bin) use ($latitude, $longitude): WasteBin {
                    $lat1 = deg2rad($latitude);
                    $lat2 = deg2rad((float) $bin->latitude);
                    $deltaLat = $lat2 - $lat1;
                    $deltaLon = deg2rad((float) $bin->longitude - $longitude);
                    $a = sin($deltaLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;
                    $bin->setAttribute('distance_km', round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2));

                    return $bin;
                })
                ->filter(fn (WasteBin $bin): bool => $bin->distance_km <= $radius)
                ->sortBy('distance_km')->values();
            $page = LengthAwarePaginator::resolveCurrentPage();
            $bins = new LengthAwarePaginator(
                $bins->forPage($page, $perPage)->values(), $bins->count(), $perPage, $page,
                ['path' => $request->url(), 'query' => $request->query()],
            );
        } else {
            $bins = $query->orderBy('fill_level', 'desc')->paginate($perPage);
        }

        return response()->json($bins);
    }

    /**
     * POST /api/bins  (admin only)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'zone_id' => ['required', 'exists:zones,id'],
            'location_description' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'waste_type' => ['required', 'in:general,recyclable,organic,hazardous'],
            'capacity_liters' => ['nullable', 'integer', 'min:50', 'max:10000'],
            'is_smart' => ['boolean'],
        ]);

        $bin = DB::transaction(function () use ($data): WasteBin {
            $createdBin = WasteBin::create([...$data, 'bin_code' => 'TMP-'.Str::random(16)]);
            $createdBin->update(['bin_code' => WasteBin::generateBinCode($createdBin->id)]);

            return $createdBin;
        });
        AuditLog::record('bin.created', $bin, "Created bin {$bin->bin_code}.", [], $bin->only([
            'bin_code', 'zone_id', 'location_description', 'waste_type', 'capacity_liters', 'is_smart',
        ]));

        return response()->json(['message' => 'Bin created.', 'data' => $bin->load('zone')], 201);
    }

    /**
     * GET /api/bins/{id}
     */
    public function show(Request $request, WasteBin $bin): JsonResponse
    {
        // Same visibility rule as index(): citizens → own zone, collectors → bins on their active routes.
        if (! WasteBin::visibleTo($request->user())->whereKey($bin->getKey())->exists()) {
            return response()->json(['message' => 'You do not have access to this bin.'], 403);
        }

        $relations = ['zone'];
        if ($request->user()->role === 'admin') {
            $relations['collections'] = fn ($query) => $query
                ->with('collector:id,first_name,last_name')
                ->latest()
                ->limit(10);
        } elseif ($request->user()->role === 'collector') {
            $collectorId = $request->user()->id;
            $relations['collections'] = fn ($query) => $query
                ->where('collector_id', $collectorId)
                ->with('collector:id,first_name,last_name')
                ->latest()
                ->limit(10);
        }

        return response()->json([
            'data' => $bin->load($relations),
        ]);
    }

    /**
     * PUT /api/bins/{id}  (admin only)
     *
     * Manual status changes are validated against fill level to prevent
     * inconsistent state (e.g., status=active with fill_level=95).
     */
    public function update(Request $request, WasteBin $bin): JsonResponse
    {
        $data = $request->validate([
            'location_description' => ['sometimes', 'string', 'max:255'],
            'waste_type' => ['sometimes', 'in:general,recyclable,organic,hazardous'],
            'capacity_liters' => ['sometimes', 'integer', 'min:50'],
            'fill_level' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'status' => ['sometimes', 'in:active,full,damaged,inactive'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
        ]);

        // Guard: if admin explicitly sets status=active but fill_level>=85, reject
        $newFill = $data['fill_level'] ?? $bin->fill_level;
        $newStatus = $data['status'] ?? $bin->status;
        if ($newStatus === 'active' && $newFill >= 85) {
            return response()->json([
                'message' => 'Cannot set status to active when fill level is 85% or higher.',
            ], 422);
        }

        $oldValues = $bin->only(array_keys($data));
        $bin->update($data);
        AuditLog::record('bin.updated', $bin, "Updated bin {$bin->bin_code}.", $oldValues, $bin->only(array_keys($data)));

        return response()->json(['message' => 'Bin updated.', 'data' => $bin->fresh()]);
    }

    /**
     * DELETE /api/bins/{id}  (admin only)
     *
     * Prevents deletion of bins that have collection history to preserve data integrity.
     */
    public function destroy(WasteBin $bin): JsonResponse
    {
        return DB::transaction(function () use ($bin): JsonResponse {
            // Collection recording takes this same lock before inserting.
            $lockedBin = WasteBin::lockForUpdate()->findOrFail($bin->id);
            if ($lockedBin->collections()->exists()) {
                return response()->json([
                    'message' => 'Cannot delete a bin with existing collection records. Deactivate it instead.',
                ], 422);
            }

            AuditLog::record('bin.deleted', $lockedBin, "Deleted bin {$lockedBin->bin_code}.", $lockedBin->only([
                'bin_code', 'zone_id', 'location_description', 'status',
            ]));
            $lockedBin->delete();

            return response()->json(['message' => 'Bin deleted.']);
        });
    }

    /**
     * POST /api/bins/{id}/collect  (collector only)
     *
     * Concurrency protection — two layers:
     *
     * Layer 1 — Pessimistic row lock (lockForUpdate):
     *   The bin row is locked for the duration of the transaction.
     *   Any second request arriving while the first is processing will
     *   block at the SELECT ... FOR UPDATE until the first commit/rollback,
     *   then re-check the duplicate condition against the now-committed data.
     *
     * Layer 2 — Database unique constraint:
     *   A UNIQUE index on (bin_id, collector_id, collected_date) guarantees
     *   that even if two requests somehow slip past the application check
     *   simultaneously (e.g., different DB connections), the second INSERT
     *   will fail at the engine level with a duplicate-key error (23000).
     *   The UniqueConstraintViolationException is caught and converted to
     *   a friendly 409 response — no stack trace is ever exposed.
     *
     * Other checks:
     *  - Bin must be operational (not damaged/inactive).
     *  - Collector must be assigned to an active route that includes this bin.
     */
    public function collect(Request $request, WasteBin $bin): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'uuid'],
            'waste_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'route_id' => ['nullable', 'exists:collection_routes,id'],
            'task_id' => ['nullable', 'integer', 'exists:collection_tasks,id'],
        ]);

        $collector = $request->user();
        if ($replay = $this->existingIdempotentCollection($collector->id, $bin, $data)) {
            return $replay;
        }
        $task = null;
        if (! empty($data['task_id'])) {
            $task = CollectionTask::find($data['task_id']);
            if (! $task || $task->collector_id !== $collector->id || $task->bin_id !== $bin->id) {
                return response()->json(['message' => 'This collection task is not assigned to you or this bin.'], 403);
            }
            if ($task->status !== 'in_progress') {
                // Duplicate submissions (task already completed / recorded today) and missed
                // tasks are conflicts; anything else means the collector must start the task first.
                $alreadyCollectedToday = $bin->collections()
                    ->where('collector_id', $collector->id)
                    ->whereDate('collection_day', today()->toDateString())
                    ->exists();
                if (in_array($task->status, ['completed', 'missed'], true) || $alreadyCollectedToday) {
                    return response()->json(['message' => 'This task is '.$task->status.' and cannot record another collection.'], 409);
                }

                return response()->json(['message' => 'Start the assigned task before recording its collection.'], 422);
            }
            if (! empty($data['route_id']) && (int) $data['route_id'] !== $task->route_id) {
                return response()->json(['message' => 'The task route does not match the collection route.'], 422);
            }
            $data['route_id'] = $task->route_id;
        }

        // Check 1 — bin must be operational (fast, before acquiring any lock)
        if (! $bin->isOperational()) {
            return response()->json([
                'message' => "Cannot collect bin {$bin->bin_code}: status is {$bin->status}.",
            ], 422);
        }

        // Check 2 — collector must be on a route that contains this bin
        $routeQuery = $collector->assignedRoutes()
            ->where('status', 'active')
            ->whereHas('bins', fn ($q) => $q->where('waste_bins.id', $bin->id));

        if (! empty($data['route_id'])) {
            $routeQuery->whereKey($data['route_id']);
        }

        $route = $routeQuery->first();

        if (! $route) {
            return response()->json([
                'message' => 'Forbidden. This bin is not on any of your assigned routes.',
            ], 403);
        }

        $localDay = today();
        $legacyRangeStart = $localDay->copy()->startOfDay();
        $legacyRangeEnd = $localDay->copy()->endOfDay();
        if (DB::getDriverName() === 'sqlite') {
            $legacyRangeStart->utc();
            $legacyRangeEnd->utc();
        }

        try {
            DB::transaction(function () use ($bin, $collector, $data, $route, $task, $localDay, $legacyRangeStart, $legacyRangeEnd) {

                // Serialize collection recording with route deletion and edits.
                $lockedRoute = CollectionRoute::lockForUpdate()->find($route->id);
                if (! $lockedRoute || $lockedRoute->status !== 'active'
                    || (int) $lockedRoute->assigned_collector_id !== (int) $collector->id) {
                    throw new \RuntimeException('This route is no longer available to the collector.');
                }

                // ── Layer 1: pessimistic lock ─────────────────────────────
                // Lock the bin row so concurrent requests queue up here.
                // After acquiring the lock we re-read the bin to ensure the
                // status has not changed since the checks above.
                $lockedBin = WasteBin::lockForUpdate()->find($bin->id);

                if (! $lockedBin || ! $lockedBin->isOperational()) {
                    throw new \RuntimeException(
                        "Bin {$bin->bin_code} is no longer available for collection."
                    );
                }

                $lockedTask = null;
                if ($task) {
                    $lockedTask = CollectionTask::lockForUpdate()->find($task->id);
                    if (! $lockedTask || $lockedTask->collector_id !== $collector->id
                        || $lockedTask->bin_id !== $lockedBin->id || $lockedTask->status !== 'in_progress') {
                        throw new \RuntimeException('This task is no longer available for completion.');
                    }
                } else {
                    $lockedTask = CollectionTask::where('collector_id', $collector->id)
                        ->where('bin_id', $lockedBin->id)
                        ->where('route_id', $route->id)
                        ->whereDate('scheduled_date', $localDay->toDateString())
                        ->whereIn('status', ['assigned', 'pending', 'in_progress', 'missed'])
                        ->lockForUpdate()
                        ->first();
                    if ($lockedTask && $lockedTask->status !== 'in_progress') {
                        throw new \RuntimeException($lockedTask->status === 'missed'
                            ? 'A missed task cannot create a collection record.'
                            : 'Start the assigned task before recording its collection.');
                    }
                }
                if ($lockedTask?->collection()->exists()) {
                    throw new \RuntimeException('This task already has a collection record.');
                }

                // Check duplicate inside the locked transaction so the second
                // request will see the first's committed record.
                $alreadyCollected = $lockedBin->collections()
                    ->where('collector_id', $collector->id)
                    ->where(function ($query) use ($localDay, $legacyRangeStart, $legacyRangeEnd): void {
                        $query->whereDate('collection_day', $localDay->toDateString())
                            ->orWhere(function ($legacyQuery) use ($legacyRangeStart, $legacyRangeEnd): void {
                                $legacyQuery->whereNull('collection_day')
                                    ->whereBetween('collected_at', [$legacyRangeStart, $legacyRangeEnd]);
                            });
                    })
                    ->exists();

                if ($alreadyCollected) {
                    throw new \RuntimeException(
                        "Bin {$bin->bin_code} has already been collected today."
                    );
                }

                // Record a vehicle only when the collector and route identify exactly one active vehicle.
                // Ambiguous/unassigned use stays null instead of being misattributed in analytics.
                $assignedVehicles = Vehicle::query()
                    ->select(['id', 'vehicle_code', 'plate_number'])
                    ->where('assigned_route_id', $route->id)
                    ->where('assigned_collector_id', $collector->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->get();
                $recordedVehicle = $assignedVehicles->count() === 1 ? $assignedVehicles->first() : null;
                $vehicleId = $recordedVehicle?->id;

                // ── Layer 2: insert (unique constraint is the last safety net) ──
                $lockedBin->collections()->create([
                    'idempotency_key' => $data['idempotency_key'] ?? null,
                    'task_id' => $lockedTask?->id,
                    'vehicle_id' => $vehicleId,
                    'vehicle_code_snapshot' => $recordedVehicle?->vehicle_code,
                    'vehicle_plate_snapshot' => $recordedVehicle?->plate_number,
                    'collector_id' => $collector->id,
                    'route_id' => $data['route_id'] ?? $route->id,
                    'fill_level_at_collection' => $lockedBin->fill_level,
                    'waste_weight_kg' => $data['waste_weight_kg'] ?? null,
                    'waste_type' => $lockedBin->waste_type,
                    'notes' => $data['notes'] ?? null,
                    'collected_at' => now(),
                    'collection_day' => $localDay->toDateString(),
                ]);

                if ($lockedTask) {
                    $oldStatus = $lockedTask->status;
                    $lockedTask->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                        'notes' => $data['notes'] ?? $lockedTask->notes,
                    ]);
                    AuditLog::record('collection_task.completed', $lockedTask,
                        "Collection task {$lockedTask->id} completed with a recorded collection.",
                        ['status' => $oldStatus], ['status' => 'completed']);
                }

                // Reset the bin — write directly to bypass the Eloquent saving hook
                DB::table('waste_bins')->where('id', $lockedBin->id)->update([
                    'fill_level' => 0,
                    'status' => 'active',
                    'last_collected_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        } catch (UniqueConstraintViolationException) {
            if ($replay = $this->existingIdempotentCollection($collector->id, $bin, $data)) {
                return $replay;
            }

            // Layer 2 caught a duplicate that slipped past layer 1
            return response()->json([
                'message' => "Bin {$bin->bin_code} has already been collected today.",
            ], 409);

        } catch (\RuntimeException $e) {
            if ($replay = $this->existingIdempotentCollection($collector->id, $bin, $data)) {
                return $replay;
            }

            // Application-level duplicate or status change detected inside the lock
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => 'Bin marked as collected.',
            'data' => $bin->fresh(),
        ]);
    }

    /** Return the original response for a matching retry, or 409 if the key was reused. */
    private function existingIdempotentCollection(int $collectorId, WasteBin $bin, array $data): ?JsonResponse
    {
        $key = $data['idempotency_key'] ?? null;
        if (! $key) {
            return null;
        }

        $collection = Collection::query()
            ->where('collector_id', $collectorId)
            ->where('idempotency_key', $key)
            ->first();
        if (! $collection) {
            return null;
        }

        $sameRequest = (int) $collection->bin_id === (int) $bin->id
            && (! array_key_exists('route_id', $data) || (int) $collection->route_id === (int) $data['route_id'])
            && (! array_key_exists('task_id', $data) || (int) $collection->task_id === (int) $data['task_id'])
            && $this->sameCollectionWeight($collection->waste_weight_kg, $data['waste_weight_kg'] ?? null)
            && ($collection->notes ?? null) === ($data['notes'] ?? null);

        if (! $sameRequest) {
            return response()->json(['message' => 'This idempotency key was already used for a different collection.'], 409);
        }

        return response()->json([
            'message' => 'Bin marked as collected.',
            'data' => $bin->fresh(),
        ]);
    }

    private function sameCollectionWeight(mixed $stored, mixed $submitted): bool
    {
        if ($stored === null || $submitted === null || $submitted === '') {
            return $stored === null && ($submitted === null || $submitted === '');
        }

        return number_format((float) $stored, 2, '.', '') === number_format((float) $submitted, 2, '.', '');
    }

    /**
     * PATCH /api/bins/{id}/fill-level  (admin only — trusted sensor integration)
     *
     * Only updates the fill level on operational bins.
     * Damaged and inactive bins do not have their level updated by sensors.
     */
    public function updateFillLevel(Request $request, WasteBin $bin): JsonResponse
    {
        $request->validate([
            'fill_level' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        if (! $bin->isOperational()) {
            return response()->json([
                'message' => "Cannot update fill level of a {$bin->status} bin.",
            ], 422);
        }

        $previousFillLevel = $bin->fill_level;
        $bin->update(['fill_level' => $request->fill_level]);
        AuditLog::record('bin.fill_level_updated', $bin, "Updated fill level for bin {$bin->bin_code}.",
            ['fill_level' => $previousFillLevel], ['fill_level' => $bin->fill_level]);
        $this->notifyIfBinBecameFull($bin, $previousFillLevel);

        return response()->json(['message' => 'Fill level updated.', 'data' => $bin->fresh()]);
    }

    /** Create or rotate the one-time device credential for a smart bin. */
    public function provisionDeviceToken(WasteBin $bin): JsonResponse
    {
        if (! $bin->is_smart) {
            return response()->json(['message' => 'Only smart bins can have device credentials.'], 422);
        }

        $token = Str::random(64);
        DB::table('devices')->updateOrInsert(
            ['bin_id' => $bin->id],
            [
                'device_code' => $bin->bin_code.'-SENSOR',
                'api_token' => hash('sha256', $token),
                'last_seen_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
        AuditLog::record('bin.device_token_rotated', $bin, "Rotated device token for bin {$bin->bin_code}.", [], ['token_rotated' => true]);

        return response()->json([
            'message' => 'Device token created. Store it securely; it will not be shown again.',
            'data' => ['bin_id' => $bin->id, 'device_code' => $bin->bin_code.'-SENSOR', 'token' => $token],
        ], 201);
    }

    /** Show device registration and 24-hour connectivity state for administrators. */
    public function devices(): JsonResponse
    {
        $latestReadingIds = DB::table('device_readings')->selectRaw('device_id, MAX(id) AS latest_id')->groupBy('device_id');
        $readingStats = DB::table('device_readings')->where('received_at', '>=', now()->subDays(7))
            ->select('device_id')
            ->selectRaw('SUM(CASE WHEN received_at >= ? THEN 1 ELSE 0 END) AS readings_last_24h', [now()->subDay()])
            ->selectRaw('COUNT(*) AS readings_last_7d')->groupBy('device_id');
        $devices = DB::table('waste_bins')
            ->leftJoin('devices', 'devices.bin_id', '=', 'waste_bins.id')
            ->leftJoinSub($latestReadingIds, 'latest_reading_key', 'latest_reading_key.device_id', '=', 'devices.id')
            ->leftJoin('device_readings as latest_readings', 'latest_readings.id', '=', 'latest_reading_key.latest_id')
            ->leftJoinSub($readingStats, 'reading_stats', 'reading_stats.device_id', '=', 'devices.id')
            ->where('waste_bins.is_smart', true)
            ->whereNull('waste_bins.deleted_at')
            ->select([
                'waste_bins.id as bin_id', 'waste_bins.bin_code', 'devices.id as device_id',
                'devices.device_code', 'devices.last_seen_at', 'latest_readings.reading_id as latest_reading_id',
                'latest_readings.fill_level as latest_fill_level', 'latest_readings.received_at as latest_received_at',
                'reading_stats.readings_last_24h', 'reading_stats.readings_last_7d',
            ])
            ->orderBy('waste_bins.bin_code')
            ->get()
            ->map(function (object $device): object {
                $lastSeen = $device->last_seen_at ? Carbon::parse($device->last_seen_at) : null;
                $device->connection_status = $lastSeen === null
                    ? 'never_connected'
                    : ($lastSeen->greaterThanOrEqualTo(now()->subHours(24)) ? 'online' : 'offline');
                $device->latest_reading = $device->latest_reading_id ? (object) [
                    'reading_id' => $device->latest_reading_id,
                    'fill_level' => $device->latest_fill_level,
                    'received_at' => $device->latest_received_at,
                ] : null;
                $device->readings_last_24h = (int) ($device->readings_last_24h ?? 0);
                $device->readings_last_7d = (int) ($device->readings_last_7d ?? 0);
                $device->health_status = ! $device->device_id ? 'not_registered'
                    : ($lastSeen === null ? 'never_connected'
                        : ($lastSeen->lt(now()->subHours(24)) ? 'offline'
                            : ($lastSeen->lt(now()->subHours(6)) ? 'stale' : 'healthy')));

                return $device;
            });

        return response()->json(['data' => $devices]);
    }

    /** List the accepted sensor history for an administrator. */
    public function deviceReadings(WasteBin $bin): JsonResponse
    {
        if (! $bin->is_smart) {
            return response()->json(['message' => 'Sensor history is available only for smart bins.'], 422);
        }

        $deviceId = DB::table('devices')->where('bin_id', $bin->id)->value('id');
        if (! $deviceId) {
            return response()->json(['data' => [], 'message' => 'No device has been registered for this bin.']);
        }

        return response()->json(DB::table('device_readings')->where('device_id', $deviceId)
            ->orderByDesc('received_at')->paginate(100));
    }

    /** Accept a fill reading authenticated by the bin's provisioned bearer token. */
    public function updateDeviceFillLevel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fill_level' => ['required', 'integer', 'min:0', 'max:100'],
            'reading_id' => ['required', 'string', 'max:100'],
            'reported_at' => ['sometimes', 'nullable', 'date'],
        ]);
        $token = $request->bearerToken();
        $device = $token ? DB::table('devices')->where('api_token', hash('sha256', $token))->first() : null;

        if (! $device) {
            return response()->json(['message' => 'Invalid device credentials.'], 401);
        }

        $bin = WasteBin::find($device->bin_id);
        if (! $bin || ! $bin->is_smart) {
            return response()->json(['message' => 'Device is not linked to an active smart bin.'], 401);
        }

        if (! $bin->isOperational()) {
            return response()->json(['message' => "Cannot update fill level of a {$bin->status} bin."], 422);
        }

        if (DB::table('device_readings')->where('device_id', $device->id)->where('reading_id', $data['reading_id'])->exists()) {
            DB::table('devices')->where('id', $device->id)->update(['last_seen_at' => now(), 'updated_at' => now()]);

            return response()->json(['message' => 'Duplicate sensor reading acknowledged.', 'duplicate' => true]);
        }

        $previousFillLevel = $bin->fill_level;
        try {
            DB::transaction(function () use ($bin, $device, $data): void {
                DB::table('device_readings')->insert([
                    'device_id' => $device->id,
                    'reading_id' => $data['reading_id'],
                    'fill_level' => $data['fill_level'],
                    'reported_at' => ! empty($data['reported_at'])
                        ? Carbon::parse($data['reported_at'])
                            ->setTimezone(config('app.timezone'))->toDateTimeString()
                        : null,
                    'received_at' => now(),
                ]);
                $bin->update(['fill_level' => $data['fill_level']]);
                DB::table('devices')->where('id', $device->id)->update(['last_seen_at' => now(), 'updated_at' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Duplicate sensor reading acknowledged.', 'duplicate' => true]);
        }
        $this->notifyIfBinBecameFull($bin, $previousFillLevel);

        return response()->json(['message' => 'Fill level updated.', 'duplicate' => false, 'data' => $bin->fresh()]);
    }

    private function notifyIfBinBecameFull(WasteBin $bin, int $previousFillLevel): void
    {
        if ($previousFillLevel >= 85 || $bin->fill_level < 85) {
            return;
        }

        $userIds = User::where('role', 'admin')->pluck('id');
        $routeCollectorIds = CollectionRoute::whereHas('bins', fn ($query) => $query->where('waste_bins.id', $bin->id))
            ->whereNotNull('assigned_collector_id')
            ->pluck('assigned_collector_id');

        foreach ($userIds->merge($routeCollectorIds)->unique() as $userId) {
            Notification::send(
                $userId,
                'Smart bin is full',
                "Bin {$bin->bin_code} has reached {$bin->fill_level}% capacity.",
                'bin_full',
                $bin,
            );
        }

        // Email administrators so they are alerted even when not watching the dashboard.
        // Collectors receive in-app notifications; they check the app as part of their workflow.
        $bin->loadMissing('zone');
        $adminRecipients = User::where('role', 'admin')
            ->where('status', 'active')
            ->get(['email', 'first_name', 'last_name'])
            ->map(fn (User $admin): array => [
                'email' => $admin->email,
                'name' => $admin->full_name,
            ])->all();

        MailService::queueMany($adminRecipients, new BinFull($bin));
    }
}
