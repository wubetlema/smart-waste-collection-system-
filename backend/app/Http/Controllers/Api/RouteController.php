<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Models\WasteBin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RouteController extends Controller
{
    /**
     * GET /api/routes  (admin only)
     */
    public function index(Request $request): JsonResponse
    {
        $query = CollectionRoute::withCount([
            'tasks as pending_tasks_count' => fn ($tasks) => $tasks->whereIn('status', ['assigned', 'pending', 'in_progress']),
        ])->with([
            'collector:id,first_name,last_name',
            'bins:id,bin_code,location_description,fill_level',
        ]);

        if ($request->user()->role === 'collector') {
            $query->where('assigned_collector_id', $request->user()->id);
        }

        $routes = $query->latest()->get();
        $completedBins = Collection::whereIn('route_id', $routes->pluck('id'))
            ->whereDate('collection_day', today())->get(['route_id', 'bin_id'])->groupBy('route_id');
        foreach ($routes as $route) {
            $binIds = $route->bins->pluck('id');
            $completed = ($completedBins->get($route->id) ?? collect())->pluck('bin_id')->unique()->intersect($binIds)->count();
            $route->setAttribute('summary', [
                'date' => today()->toDateString(),
                'total_bins' => $binIds->count(),
                'completed_collections' => $completed,
                'remaining_collections' => $binIds->count() - $completed,
            ]);
        }

        return response()->json(['data' => $routes]);
    }

    /**
     * POST /api/routes  (admin only)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'assigned_collector_id' => ['nullable', 'exists:users,id'],
            'total_distance_km' => ['nullable', 'numeric'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'frequency' => ['sometimes', 'in:daily,alternate,weekly'],
            'status' => ['sometimes', 'in:active,inactive,suspended'],
            'bin_ids' => ['sometimes', 'array'],
            'bin_ids.*' => ['integer', 'distinct', 'exists:waste_bins,id'],
        ]);

        // Verify assigned user is a collector
        if (! empty($data['assigned_collector_id'])) {
            $isCollector = User::where('id', $data['assigned_collector_id'])
                ->where('role', 'collector')->where('status', 'active')->exists();
            if (! $isCollector) {
                return response()->json(['message' => 'Assigned user is not an active collector.'], 422);
            }
        }

        $binIds = $data['bin_ids'] ?? [];
        unset($data['bin_ids']);
        $result = DB::transaction(function () use ($data, $binIds): CollectionRoute|JsonResponse {
            if (($data['status'] ?? 'active') === 'active') {
                $error = $this->validateActiveRouteBins($binIds);
                if ($error) {
                    return $error;
                }
            }

            $route = CollectionRoute::create($data);
            $this->syncBins($route, $binIds);
            AuditLog::record('route.created', $route, "Created route {$route->name}.", [], [
                ...$route->only(['name', 'assigned_collector_id', 'status']),
                'bin_ids' => $route->bins()->pluck('waste_bins.id')->all(),
            ]);

            return $route;
        });
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $route = $result;

        return response()->json(['message' => 'Route created.', 'data' => $route->load('collector')], 201);
    }

    /**
     * GET /api/routes/{route}  (admin only)
     */
    public function show(CollectionRoute $route): JsonResponse
    {
        return response()->json([
            'data' => $route->load('collector:id,first_name,last_name', 'bins', 'schedules'),
        ]);
    }

    /**
     * PUT /api/routes/{route}  (admin only)
     */
    public function update(Request $request, CollectionRoute $route): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'assigned_collector_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'confirm_collector_change' => ['sometimes', 'boolean'],
            'total_distance_km' => ['sometimes', 'nullable', 'numeric'],
            'start_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'frequency' => ['sometimes', 'in:daily,alternate,weekly'],
            'status' => ['sometimes', 'in:active,inactive,suspended'],
            'bin_ids' => ['sometimes', 'array'],
            'bin_ids.*' => ['integer', 'distinct', 'exists:waste_bins,id'],
        ]);

        if (! empty($data['assigned_collector_id'])) {
            $isCollector = User::where('id', $data['assigned_collector_id'])
                ->where('role', 'collector')->where('status', 'active')->exists();
            if (! $isCollector) {
                return response()->json(['message' => 'Assigned user is not an active collector.'], 422);
            }
        }

        $binIds = $data['bin_ids'] ?? null;
        unset($data['bin_ids']);
        $confirmCollectorChange = $data['confirm_collector_change'] ?? false;
        unset($data['confirm_collector_change']);
        $result = DB::transaction(function () use ($route, $data, $binIds, $confirmCollectorChange): CollectionRoute|JsonResponse {
            $lockedRoute = CollectionRoute::lockForUpdate()->findOrFail($route->id);
            $collectorChanged = array_key_exists('assigned_collector_id', $data)
                && (string) $data['assigned_collector_id'] !== (string) $lockedRoute->assigned_collector_id;
            if ($collectorChanged && ! $confirmCollectorChange) {
                $pendingCount = $lockedRoute->tasks()->whereIn('status', ['assigned', 'pending', 'in_progress'])->count();
                if ($pendingCount > 0) {
                    return response()->json([
                        'code' => 'route_has_pending_tasks',
                        'message' => 'Changing the collector leaves existing tasks assigned to their current collector.',
                        'pending_tasks_count' => $pendingCount,
                    ], 409);
                }
            }
            $targetStatus = $data['status'] ?? $lockedRoute->status;
            $effectiveBinIds = $binIds ?? $lockedRoute->bins()->pluck('waste_bins.id')->all();
            if ($targetStatus === 'active') {
                $error = $this->validateActiveRouteBins($effectiveBinIds, $lockedRoute->id);
                if ($error) {
                    return $error;
                }
            }

            $oldValues = $lockedRoute->only(array_keys($data));
            if ($binIds !== null) {
                $oldValues['bin_ids'] = $lockedRoute->bins()->pluck('waste_bins.id')->all();
            }
            $lockedRoute->update($data);
            if ($binIds !== null) {
                $this->syncBins($lockedRoute, $binIds);
            }
            $newValues = $lockedRoute->only(array_keys($data));
            if ($binIds !== null) {
                $newValues['bin_ids'] = $lockedRoute->bins()->pluck('waste_bins.id')->all();
            }
            AuditLog::record('route.updated', $lockedRoute, "Updated route {$lockedRoute->name}.", $oldValues, $newValues);

            return $lockedRoute;
        });
        if ($result instanceof JsonResponse) {
            return $result;
        }
        $route = $result;

        return response()->json(['message' => 'Route updated.', 'data' => $route->fresh()->load('collector')]);
    }

    /**
     * DELETE /api/routes/{route}  (admin only)
     */
    public function destroy(CollectionRoute $route): JsonResponse
    {
        return DB::transaction(function () use ($route): JsonResponse {
            $lockedRoute = CollectionRoute::lockForUpdate()->findOrFail($route->id);
            if ($lockedRoute->collections()->exists()) {
                return response()->json([
                    'message' => 'This route has collection history. Set it to inactive instead of deleting it.',
                ], 422);
            }
            AuditLog::record('route.deleted', $lockedRoute, "Deleted route {$lockedRoute->name}.", [
                ...$lockedRoute->only(['name', 'assigned_collector_id', 'status']),
                'bin_ids' => $lockedRoute->bins()->pluck('waste_bins.id')->all(),
            ]);
            $lockedRoute->delete();

            return response()->json(['message' => 'Route deleted.']);
        });
    }

    /** Lock and validate route stops before writing so concurrent route edits serialize per bin. */
    private function validateActiveRouteBins(array $binIds, ?int $exceptRouteId = null): ?JsonResponse
    {
        if ($binIds === []) {
            return response()->json(['message' => 'An active route must contain at least one bin.'], 422);
        }
        $bins = WasteBin::whereIn('id', $binIds)->lockForUpdate()->get(['id', 'bin_code', 'status']);
        if ($bins->count() !== count(array_unique($binIds))) {
            return response()->json(['message' => 'One or more selected bins no longer exist.'], 422);
        }
        $unavailable = $bins->first(fn (WasteBin $bin): bool => ! $bin->isOperational());
        if ($unavailable) {
            return response()->json([
                'message' => "Bin {$unavailable->bin_code} is {$unavailable->status} and cannot be assigned to an active route.",
            ], 422);
        }

        $conflict = DB::table('route_bins')
            ->join('collection_routes', 'collection_routes.id', '=', 'route_bins.route_id')
            ->whereIn('route_bins.bin_id', $binIds)
            ->where('collection_routes.status', 'active')
            ->whereNull('collection_routes.deleted_at')
            ->when($exceptRouteId, fn ($query) => $query->where('collection_routes.id', '<>', $exceptRouteId))
            ->select('route_bins.bin_id')
            ->first();
        if ($conflict) {
            $bin = $bins->firstWhere('id', (int) $conflict->bin_id);

            return response()->json([
                'message' => 'A bin cannot be assigned to more than one active route.',
                'bin_code' => $bin?->bin_code,
            ], 409);
        }

        return null;
    }

    private function syncBins(CollectionRoute $route, array $binIds): void
    {
        $route->bins()->sync(collect($binIds)->values()->mapWithKeys(
            fn (int $binId, int $index): array => [$binId => ['sequence' => $index + 1]],
        )->all());
    }
}
