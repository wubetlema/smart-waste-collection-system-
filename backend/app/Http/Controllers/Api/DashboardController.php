<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\CollectionRoute;
use App\Models\CollectionTask;
use App\Models\Report;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WasteBin;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class DashboardController extends Controller
{
    /**
     * GET /api/analytics/admin
     * Operational analytics for the requested local calendar date range.
     */
    /**
     * SQLite may persist DATE columns as 'Y-m-d H:i:s' strings, which breaks
     * boundary comparisons against plain 'Y-m-d' bounds (the upper bound day
     * is excluded). Normalize the column through date() on SQLite; MySQL DATE
     * columns are already date-only.
     */
    private function dayColumn(string $column): Expression
    {
        return DB::getDriverName() === 'sqlite'
            ? DB::raw("date({$column})")
            : DB::raw($column);
    }

    public function analytics(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'zone_id' => ['nullable', 'integer', 'exists:zones,id'],
            'collector_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        if (! empty($validated['collector_id']) && ! User::collectors()->whereKey($validated['collector_id'])->exists()) {
            throw ValidationException::withMessages(['collector_id' => ['The selected account is not a collector.']]);
        }
        $today = now();
        if (isset($validated['from'])) {
            $from = Carbon::parse($validated['from'])->startOfDay();
        } elseif (isset($validated['to'])) {
            $from = Carbon::parse($validated['to'])->subDays(29)->startOfDay();
        } else {
            $from = $today->copy()->subDays(29)->startOfDay();
        }
        if (isset($validated['to'])) {
            $to = Carbon::parse($validated['to'])->endOfDay();
        } elseif (isset($validated['from'])) {
            $to = Carbon::parse($validated['from'])->addDays(29)->endOfDay();
        } else {
            $to = $today->endOfDay();
        }
        if ($from->gt($to)) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        if ($from->diffInDays($to->copy()->startOfDay()) > 365) {
            throw ValidationException::withMessages(['to' => 'The selected analytics period cannot exceed 366 calendar days.']);
        }

        $legacyFrom = $from->copy();
        $legacyTo = $to->copy();
        if (DB::getDriverName() === 'sqlite') {
            // Legacy SQLite timestamps are stored in UTC; collection_day is the local calendar date.
            $legacyFrom->utc();
            $legacyTo->utc();
        }
        $fromDay = $from->toDateString();
        $toDay = $to->toDateString();
        $collectionRange = Collection::query()->where(function ($query) use ($fromDay, $toDay, $legacyFrom, $legacyTo): void {
            $query->whereBetween($this->dayColumn('collection_day'), [$fromDay, $toDay])
                ->orWhere(function ($legacy) use ($legacyFrom, $legacyTo): void {
                    $legacy->whereNull('collection_day')->whereBetween('collected_at', [$legacyFrom, $legacyTo]);
                });
        });
        $taskRange = CollectionTask::query()->whereBetween($this->dayColumn('scheduled_date'), [$fromDay, $toDay]);
        if (! empty($validated['zone_id'])) {
            $zoneId = (int) $validated['zone_id'];
            $collectionRange->whereHas('bin', fn ($query) => $query->where('zone_id', $zoneId));
            $taskRange->whereHas('bin', fn ($query) => $query->where('zone_id', $zoneId));
        }
        if (! empty($validated['collector_id'])) {
            $collectorId = (int) $validated['collector_id'];
            $collectionRange->where('collector_id', $collectorId);
            $taskRange->where('collector_id', $collectorId);
        }
        $driver = DB::getDriverName();
        $localDayExpr = $driver === 'sqlite' ? "COALESCE(collection_day, date(collected_at, '+3 hours'))" : 'COALESCE(collection_day, DATE(collected_at))';
        $weekExpr = $driver === 'sqlite' ? "strftime('%Y-W%W', {$localDayExpr})" : "DATE_FORMAT({$localDayExpr}, '%x-W%v')";
        $monthExpr = $driver === 'sqlite' ? "strftime('%Y-%m', {$localDayExpr})" : "DATE_FORMAT({$localDayExpr}, '%Y-%m')";
        $taskCounts = (clone $taskRange)->select('status', DB::raw('COUNT(*) AS total'))->groupBy('status')->pluck('total', 'status');
        $planned = (int) $taskCounts->except(['cancelled'])->sum();
        $completed = (int) ($taskCounts['completed'] ?? 0);

        $daily = (clone $collectionRange)->selectRaw("{$localDayExpr} AS period, COUNT(*) AS collections, COALESCE(SUM(waste_weight_kg), 0) AS weight_kg")
            ->groupBy('period')->orderBy('period')->get();
        $weekly = (clone $collectionRange)->selectRaw("{$weekExpr} AS period, COUNT(*) AS collections, COALESCE(SUM(waste_weight_kg), 0) AS weight_kg")
            ->groupBy('period')->orderBy('period')->get();
        $monthly = (clone $collectionRange)->selectRaw("{$monthExpr} AS period, COUNT(*) AS collections, COALESCE(SUM(waste_weight_kg), 0) AS weight_kg")
            ->groupBy('period')->orderBy('period')->get();
        $zones = (clone $collectionRange)->join('waste_bins', 'collections.bin_id', '=', 'waste_bins.id')->leftJoin('zones', 'waste_bins.zone_id', '=', 'zones.id')
            ->selectRaw("COALESCE(zones.name, 'Unassigned') AS zone, COUNT(*) AS collections, COALESCE(SUM(collections.waste_weight_kg), 0) AS weight_kg")
            ->groupBy('zones.id', 'zones.name')->orderByDesc('weight_kg')->get();
        $collectors = User::collectors()
            ->when(! empty($validated['collector_id']), fn ($query) => $query->where('users.id', (int) $validated['collector_id']))
            ->when(! empty($validated['zone_id']), function ($query) use ($validated, $fromDay, $toDay): void {
                $query->whereExists(function ($subquery) use ($validated, $fromDay, $toDay): void {
                    $subquery->selectRaw('1')->from('collection_tasks as zone_filter_tasks')
                        ->join('waste_bins as zone_filter_bins', 'zone_filter_bins.id', '=', 'zone_filter_tasks.bin_id')
                        ->whereColumn('zone_filter_tasks.collector_id', 'users.id')
                        ->whereBetween($this->dayColumn('zone_filter_tasks.scheduled_date'), [$fromDay, $toDay])
                        ->where('zone_filter_bins.zone_id', (int) $validated['zone_id']);
                });
            })
            ->leftJoin('collection_tasks', function ($join) use ($fromDay, $toDay, $validated): void {
                $join->on('collection_tasks.collector_id', '=', 'users.id')
                    ->whereBetween($this->dayColumn('collection_tasks.scheduled_date'), [$fromDay, $toDay])
                    ->where('collection_tasks.status', 'completed');
                if (! empty($validated['zone_id'])) {
                    $join->whereExists(function ($subquery) use ($validated): void {
                        $subquery->selectRaw('1')->from('waste_bins as collector_zone_bins')
                            ->whereColumn('collector_zone_bins.id', 'collection_tasks.bin_id')
                            ->where('collector_zone_bins.zone_id', (int) $validated['zone_id']);
                    });
                }
            })
            ->leftJoin('collections', 'collections.task_id', '=', 'collection_tasks.id')
            ->selectRaw('users.id, users.first_name, users.last_name, COUNT(DISTINCT collection_tasks.id) AS completed_tasks, COALESCE(SUM(collections.waste_weight_kg), 0) AS weight_kg')
            ->groupBy('users.id', 'users.first_name', 'users.last_name')->orderByDesc('completed_tasks')->get();
        $vehicles = Vehicle::query()->leftJoin('collection_routes as assigned_routes', 'vehicles.assigned_route_id', '=', 'assigned_routes.id')
            ->leftJoin('collections', function ($join) use ($fromDay, $toDay, $legacyFrom, $legacyTo, $validated): void {
                $join->on('collections.vehicle_id', '=', 'vehicles.id')->where(function ($range) use ($fromDay, $toDay, $legacyFrom, $legacyTo): void {
                    $range->whereBetween($this->dayColumn('collections.collection_day'), [$fromDay, $toDay])
                        ->orWhere(function ($legacy) use ($legacyFrom, $legacyTo): void {
                            $legacy->whereNull('collections.collection_day')->whereBetween('collections.collected_at', [$legacyFrom, $legacyTo]);
                        });
                });
                if (! empty($validated['collector_id'])) {
                    $join->where('collections.collector_id', (int) $validated['collector_id']);
                }
                if (! empty($validated['zone_id'])) {
                    $join->whereExists(function ($subquery) use ($validated): void {
                        $subquery->selectRaw('1')->from('waste_bins as vehicle_zone_bins')
                            ->whereColumn('vehicle_zone_bins.id', 'collections.bin_id')
                            ->where('vehicle_zone_bins.zone_id', (int) $validated['zone_id']);
                    });
                }
            })
            ->leftJoin('collection_routes as collection_routes', 'collections.route_id', '=', 'collection_routes.id')
            ->selectRaw('vehicles.id, vehicles.vehicle_code, vehicles.plate_number, vehicles.status, COALESCE(collection_routes.name, assigned_routes.name) AS route_name, COUNT(collections.id) AS collections, COALESCE(SUM(collections.waste_weight_kg), 0) AS weight_kg')
            ->groupBy('vehicles.id', 'vehicles.vehicle_code', 'vehicles.plate_number', 'vehicles.status', 'collection_routes.name', 'assigned_routes.name')
            ->orderByDesc('collections')->get();
        $removedVehicles = DB::table('collections')
            ->leftJoin('vehicles', 'collections.vehicle_id', '=', 'vehicles.id')
            ->leftJoin('collection_routes', 'collections.route_id', '=', 'collection_routes.id')
            ->whereNull('vehicles.id')
            ->whereNotNull('collections.vehicle_code_snapshot')
            ->when(! empty($validated['collector_id']), fn ($query) => $query->where('collections.collector_id', (int) $validated['collector_id']))
            ->when(! empty($validated['zone_id']), function ($query) use ($validated): void {
                $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('waste_bins as removed_zone_bins')
                    ->whereColumn('removed_zone_bins.id', 'collections.bin_id')->where('removed_zone_bins.zone_id', (int) $validated['zone_id']));
            })
            ->where(function ($range) use ($fromDay, $toDay, $legacyFrom, $legacyTo): void {
                $range->whereBetween($this->dayColumn('collections.collection_day'), [$fromDay, $toDay])
                    ->orWhere(function ($legacy) use ($legacyFrom, $legacyTo): void {
                        $legacy->whereNull('collections.collection_day')->whereBetween('collections.collected_at', [$legacyFrom, $legacyTo]);
                    });
            })
            ->selectRaw("NULL AS id, collections.vehicle_code_snapshot AS vehicle_code, collections.vehicle_plate_snapshot AS plate_number, 'deleted' AS status, collection_routes.name AS route_name, COUNT(collections.id) AS collections, COALESCE(SUM(collections.waste_weight_kg), 0) AS weight_kg")
            ->groupBy('collections.vehicle_code_snapshot', 'collections.vehicle_plate_snapshot', 'collection_routes.name')
            ->get();
        $vehicles = $vehicles->concat($removedVehicles)->sortByDesc('collections')->values();
        $types = (clone $collectionRange)->selectRaw('waste_type, COUNT(*) AS collections, COALESCE(SUM(waste_weight_kg), 0) AS weight_kg')->groupBy('waste_type')->orderBy('waste_type')->get();
        $missed = (clone $taskRange)->where('status', 'missed')->with(['collector:id,first_name,last_name', 'bin:id,bin_code', 'route:id,name'])->orderBy('scheduled_date')->get(['id', 'scheduled_date', 'collector_id', 'bin_id', 'route_id', 'status'])
            ->map(fn (CollectionTask $task): array => [
                'task_id' => $task->id,
                'scheduled_date' => $task->scheduled_date?->toDateString(),
                'bin_code' => $task->bin?->bin_code,
                'collector' => trim(($task->collector?->first_name ?? '').' '.($task->collector?->last_name ?? '')),
                'route' => $task->route?->name,
                'status' => $task->status,
            ]);
        $overflowReportRange = fn ($query) => $query->where('issue_type', 'overflowing_bin')->whereBetween('created_at', [$from, $to])
            ->when(! empty($validated['zone_id']), fn ($reports) => $reports->where('zone_id', (int) $validated['zone_id']))
            ->when(! empty($validated['collector_id']), fn ($reports) => $reports->where('assigned_to', (int) $validated['collector_id']));
        $overflowBins = WasteBin::query()
            ->when(! empty($validated['zone_id']), fn ($query) => $query->where('zone_id', (int) $validated['zone_id']))
            ->when(! empty($validated['collector_id']), function ($query) use ($validated, $fromDay, $toDay): void {
                $collectorId = (int) $validated['collector_id'];
                $query->where(function ($scoped) use ($collectorId, $fromDay, $toDay): void {
                    $scoped->whereHas('collections', fn ($collections) => $collections->where('collector_id', $collectorId)->whereBetween($this->dayColumn('collection_day'), [$fromDay, $toDay]))
                        ->orWhereHas('reports', fn ($reports) => $reports->where('assigned_to', $collectorId));
                });
            })
            ->where(fn ($query) => $query->where('fill_level', '>=', 85)->orWhereHas('reports', $overflowReportRange))
            ->with('zone:id,name')
            ->withCount(['reports as overflow_reports_count' => $overflowReportRange])
            ->orderByDesc('overflow_reports_count')->orderByDesc('fill_level')->limit(20)
            ->get(['id', 'bin_code', 'zone_id', 'fill_level', 'status'])
            ->map(fn (WasteBin $bin): array => [
                'bin_code' => $bin->bin_code,
                'zone' => $bin->zone?->name,
                'fill_level_percent' => $bin->fill_level,
                'overflow_reports_in_period' => $bin->overflow_reports_count,
            ]);

        $summary = [
            'collected_weight_kg' => round((float) (clone $collectionRange)->sum('waste_weight_kg'), 2),
            'collections' => (clone $collectionRange)->count(),
            'planned_tasks' => $planned,
            'completed_tasks' => $completed,
            'missed_tasks' => (int) ($taskCounts['missed'] ?? 0),
            'completion_rate_percent' => $planned > 0 ? round($completed * 100 / $planned, 1) : 0,
            'overflow_bins' => WasteBin::where('fill_level', '>=', 85)
                ->when(! empty($validated['zone_id']), fn ($query) => $query->where('zone_id', (int) $validated['zone_id']))
                ->when(! empty($validated['collector_id']), fn ($query) => $query->whereHas('collections', fn ($collections) => $collections->where('collector_id', (int) $validated['collector_id'])->whereBetween($this->dayColumn('collection_day'), [$fromDay, $toDay])))->count(),
            'overflow_reports' => Report::where($overflowReportRange)->count(),
            'unattributed_vehicle_collections' => (clone $collectionRange)->whereNull('vehicle_id')->count(),
        ];

        $selectedCollector = ! empty($validated['collector_id']) ? User::find($validated['collector_id']) : null;
        $filterLabels = [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'zone_id' => isset($validated['zone_id']) ? (int) $validated['zone_id'] : null,
            'collector_id' => isset($validated['collector_id']) ? (int) $validated['collector_id'] : null,
            'zone' => ! empty($validated['zone_id']) ? Zone::whereKey($validated['zone_id'])->value('name') : 'All zones',
            'collector' => $selectedCollector ? trim($selectedCollector->first_name.' '.$selectedCollector->last_name) : 'All collectors',
        ];

        return response()->json([
            'date_range' => $filterLabels,
            'generated_at' => now()->toIso8601String(),
            'summary' => $summary,
            'daily' => $daily, 'weekly' => $weekly, 'monthly' => $monthly, 'zones' => $zones,
            'collectors' => $collectors, 'vehicles' => $vehicles, 'waste_types' => $types,
            'missed_tasks' => $missed, 'overflow_bins_list' => $overflowBins,
        ]);
    }

    /** Paginated administrative audit history with date and text filters. */
    public function activityLog(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $query = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->select('audit_logs.id', 'audit_logs.user_id', 'users.first_name', 'users.last_name', 'audit_logs.action',
                'audit_logs.entity_type', 'audit_logs.entity_id', 'audit_logs.description', 'audit_logs.created_at');
        if (! empty($filters['from'])) {
            $query->whereDate('audit_logs.created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('audit_logs.created_at', '<=', $filters['to']);
        }
        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn ($builder) => $builder->where('audit_logs.action', 'like', "%{$term}%")
                ->orWhere('audit_logs.description', 'like', "%{$term}%")
                ->orWhere('audit_logs.entity_type', 'like', "%{$term}%")
                ->orWhere('users.first_name', 'like', "%{$term}%")
                ->orWhere('users.last_name', 'like', "%{$term}%"));
        }

        return response()->json($query->orderByDesc('audit_logs.created_at')->paginate(50));
    }

    // ════════════════════════════════════════════════════════════════════
    //  RECYCLING ANALYTICS  (role:admin)
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/analytics/recycling
     *
     * Per-type collection statistics, separation performance, and trends.
     * Accepts the same ?from= / ?to= date range as the main analytics endpoint.
     */
    public function recyclingAnalytics(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $today = now();
        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : $today->copy()->subDays(29)->startOfDay();
        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->endOfDay()
            : $today->endOfDay();

        if ($from->gt($to)) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        $fromDay = $from->toDateString();
        $toDay = $to->toDateString();
        $driver = DB::getDriverName();

        // ── Waste types defined for the system ──────────────────────
        $allTypes = ['general', 'recyclable', 'organic', 'hazardous'];

        // ── Collections in period scoped by collection_day ──────────
        $base = Collection::query()->whereBetween($this->dayColumn('collection_day'), [$fromDay, $toDay]);

        // ── 1. Per-type totals ───────────────────────────────────────
        $typeRows = (clone $base)
            ->selectRaw('waste_type, COUNT(*) AS collections, COALESCE(SUM(waste_weight_kg), 0) AS weight_kg')
            ->groupBy('waste_type')
            ->get()
            ->keyBy('waste_type');

        $totalCollections = (clone $base)->count();
        $totalWeight = (float) (clone $base)->sum('waste_weight_kg');

        $byType = collect($allTypes)->map(function (string $type) use ($typeRows, $totalCollections, $totalWeight): array {
            $row = $typeRows->get($type);
            $count = (int) ($row?->collections ?? 0);
            $weight = (float) ($row?->weight_kg ?? 0.0);

            return [
                'type' => $type,
                'collections' => $count,
                'weight_kg' => round($weight, 2),
                'share_of_collections_pct' => $totalCollections > 0
                    ? round($count / $totalCollections * 100, 1) : 0.0,
                'share_of_weight_pct' => $totalWeight > 0
                    ? round($weight / $totalWeight * 100, 1) : 0.0,
            ];
        });

        // ── 2. Bin inventory per type ────────────────────────────────
        $binsByType = WasteBin::selectRaw('waste_type, COUNT(*) AS total_bins, SUM(CASE WHEN status IN (\'active\',\'full\') THEN 1 ELSE 0 END) AS operational_bins, ROUND(AVG(fill_level), 1) AS avg_fill_pct')
            ->groupBy('waste_type')
            ->get()
            ->keyBy('waste_type');

        $binInventory = collect($allTypes)->map(fn (string $t): array => [
            'type' => $t,
            'total_bins' => (int) ($binsByType->get($t)?->total_bins ?? 0),
            'operational_bins' => (int) ($binsByType->get($t)?->operational_bins ?? 0),
            'avg_fill_pct' => (float) ($binsByType->get($t)?->avg_fill_pct ?? 0.0),
        ]);

        // ── 3. Separation performance (recyclable + organic vs total) ─
        $recyclableWeight = (float) ($typeRows->get('recyclable')?->weight_kg ?? 0);
        $organicWeight = (float) ($typeRows->get('organic')?->weight_kg ?? 0);
        $hazardousWeight = (float) ($typeRows->get('hazardous')?->weight_kg ?? 0);
        $diverted = $recyclableWeight + $organicWeight + $hazardousWeight;

        $separationRate = $totalWeight > 0
            ? round($diverted / $totalWeight * 100, 1) : 0.0;

        $separation = [
            'total_weight_kg' => round($totalWeight, 2),
            'diverted_weight_kg' => round($diverted, 2),
            'landfill_weight_kg' => round($totalWeight - $diverted, 2),
            'separation_rate_pct' => $separationRate,
            'recyclable_weight_kg' => round($recyclableWeight, 2),
            'organic_weight_kg' => round($organicWeight, 2),
            'hazardous_weight_kg' => round($hazardousWeight, 2),
        ];

        // ── 4. Monthly trend per type ────────────────────────────────
        $monthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', date(collection_day))"
            : "DATE_FORMAT(collection_day, '%Y-%m')";

        $trend = (clone $base)
            ->selectRaw("{$monthExpr} AS month, waste_type, COUNT(*) AS collections, COALESCE(SUM(waste_weight_kg), 0) AS weight_kg")
            ->whereNotNull('collection_day')
            ->groupByRaw("{$monthExpr}, waste_type")
            ->orderBy('month')
            ->get()
            ->groupBy('month')
            ->map(fn ($rows, string $month) => [
                'month' => $month,
                'by_type' => $rows->keyBy('waste_type')
                    ->map(fn ($r): array => [
                        'collections' => (int) $r->collections,
                        'weight_kg' => (float) $r->weight_kg,
                    ]),
            ])->values();

        // ── 5. Zone breakdown by type ────────────────────────────────
        $zoneType = (clone $base)
            ->join('waste_bins', 'collections.bin_id', '=', 'waste_bins.id')
            ->leftJoin('zones', 'waste_bins.zone_id', '=', 'zones.id')
            ->selectRaw("COALESCE(zones.name, 'Unassigned') AS zone, collections.waste_type, COUNT(*) AS collections, COALESCE(SUM(collections.waste_weight_kg), 0) AS weight_kg")
            ->groupByRaw('zones.id, zones.name, collections.waste_type')
            ->orderByRaw('zones.name, collections.waste_type')
            ->get()
            ->groupBy('zone')
            ->map(fn ($rows, string $zone) => [
                'zone' => $zone,
                'by_type' => $rows->keyBy('waste_type')
                    ->map(fn ($r): array => [
                        'collections' => (int) $r->collections,
                        'weight_kg' => (float) $r->weight_kg,
                    ]),
            ])->values();

        // ── 6. Top collectors per type ───────────────────────────────
        $topCollectors = (clone $base)
            ->join('users', 'collections.collector_id', '=', 'users.id')
            ->selectRaw('users.id, CONCAT(users.first_name, \' \', users.last_name) AS name, collections.waste_type, COUNT(*) AS collections, COALESCE(SUM(collections.waste_weight_kg), 0) AS weight_kg')
            ->groupByRaw('users.id, users.first_name, users.last_name, collections.waste_type')
            ->orderByDesc('weight_kg')
            ->limit(40)
            ->get()
            ->groupBy('waste_type')
            ->map(fn ($rows): array => $rows->map(fn ($r): array => [
                'collector_id' => $r->id,
                'name' => $r->name,
                'collections' => (int) $r->collections,
                'weight_kg' => (float) $r->weight_kg,
            ])->values()->all());

        return response()->json([
            'date_range' => ['from' => $fromDay, 'to' => $toDay],
            'summary' => [
                'total_collections' => $totalCollections,
                'total_weight_kg' => round($totalWeight, 2),
                'waste_types_active' => $typeRows->count(),
            ],
            'by_type' => $byType->values(),
            'bin_inventory' => $binInventory->values(),
            'separation' => $separation,
            'monthly_trend' => $trend,
            'by_zone' => $zoneType,
            'top_collectors' => $topCollectors,
        ]);
    }

    /** Download the same analytics result as a native multi-sheet Excel workbook. */
    public function exportAnalyticsXlsx(Request $request)
    {
        if (! class_exists(ZipArchive::class)) {
            return response()->json(['message' => 'The PHP zip extension is required for XLSX export.'], 501);
        }

        $response = $this->analytics($request);
        $payload = $response->getData(true);
        $sheets = [];
        foreach ([
            'Report Period' => [array_merge($payload['date_range'] ?? [], [
                'generated_at' => $payload['generated_at'] ?? now()->toIso8601String(),
                'data_status' => empty($payload['summary']['collections']) ? 'No collections in the selected period and filters.' : 'Collections available',
            ])],
            'Summary' => [$payload['summary'] ?? []],
            'Daily' => $payload['daily'] ?? [],
            'Weekly' => $payload['weekly'] ?? [],
            'Monthly' => $payload['monthly'] ?? [],
            'Zones' => $payload['zones'] ?? [],
            'Collectors' => $payload['collectors'] ?? [],
            'Vehicles' => $payload['vehicles'] ?? [],
            'Waste Types' => $payload['waste_types'] ?? [],
            'Missed Tasks' => $payload['missed_tasks'] ?? [],
            'Overflow Bins' => $payload['overflow_bins_list'] ?? [],
        ] as $name => $rows) {
            $sheets[$name] = array_map(fn ($row) => $this->flattenAnalyticsRow((array) $row), $rows);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'smartwaste-analytics-');
        $zip = new ZipArchive;
        if ($tempPath === false || $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            if ($tempPath !== false && file_exists($tempPath)) {
                unlink($tempPath);
            }

            return response()->json(['message' => 'Unable to create the Excel workbook.'], 500);
        }

        $sheetNames = array_keys($sheets);
        $contentOverrides = '';
        $sheetRelations = '';
        $workbookSheets = '';
        foreach ($sheetNames as $index => $name) {
            $sheetId = $index + 1;
            $contentOverrides .= '<Override PartName="/xl/worksheets/sheet'.$sheetId.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetRelations .= '<Relationship Id="rId'.$sheetId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$sheetId.'.xml"/>';
            $workbookSheets .= '<sheet name="'.$this->xlsxEscape($name).'" sheetId="'.$sheetId.'" r:id="rId'.$sheetId.'"/>';
            $zip->addFromString('xl/worksheets/sheet'.$sheetId.'.xml', $this->analyticsWorksheetXml($sheets[$name]));
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$contentOverrides.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$workbookSheets.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$sheetRelations.'</Relationships>');
        $zip->close();

        $fromName = $payload['date_range']['from'] ?? 'start';
        $toName = $payload['date_range']['to'] ?? 'end';

        return response()->download($tempPath, "smartwaste-analytics-{$fromName}-to-{$toName}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function flattenAnalyticsRow(array $row, string $prefix = ''): array
    {
        $flat = [];
        foreach ($row as $key => $value) {
            $column = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $flat += $this->flattenAnalyticsRow($value, $column);
            } else {
                $flat[$column] = $value;
            }
        }

        return $flat;
    }

    private function analyticsWorksheetXml(array $rows): string
    {
        $headers = [];
        foreach ($rows as $row) {
            $headers = array_values(array_unique([...$headers, ...array_keys($row)]));
        }
        if ($headers === []) {
            $headers = ['Message'];
            $rows = [['Message' => 'No records for the selected period and filters.']];
        }
        $xmlRows = [];
        $allRows = [$headers];
        foreach ($rows as $row) {
            $allRows[] = array_map(fn ($header) => $row[$header] ?? '', $headers);
        }
        foreach ($allRows as $rowIndex => $row) {
            $cells = [];
            foreach (array_values($row) as $columnIndex => $value) {
                $cell = $this->xlsxColumnName($columnIndex + 1).($rowIndex + 1);
                if (is_numeric($value) && $value !== '') {
                    $cells[] = '<c r="'.$cell.'"><v>'.$this->xlsxEscape((string) $value).'</v></c>';
                } else {
                    $cells[] = '<c r="'.$cell.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xlsxEscape((string) ($value ?? '')).'</t></is></c>';
                }
            }
            $xmlRows[] = '<row r="'.($rowIndex + 1).'">'.implode('', $cells).'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.implode('', $xmlRows).'</sheetData></worksheet>';
    }

    private function xlsxColumnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }

    private function xlsxEscape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    // ════════════════════════════════════════════════════════════════════
    //  PUBLIC STATS  (no auth required)
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/stats
     * Aggregate counts for the public landing page.
     * No personal data is exposed.
     */
    public function publicStats(): JsonResponse
    {
        return response()->json([
            'total_bins' => WasteBin::where('status', '!=', 'inactive')->count(),
            'active_collectors' => User::collectors()->where('status', 'active')->count(),
            'registered_citizens' => User::citizens()->where('status', 'active')->count(),
            'zones_covered' => Zone::where('status', 'active')->count(),
        ]);
    }

    // ════════════════════════════════════════════════════════════════════
    //  ADMIN DASHBOARD  (role:admin enforced by route middleware)
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/dashboard/admin
     *
     * Corrections applied:
     *  - Date range filtering via ?from= and ?to= query params.
     *  - Completed / missed collection counts added.
     *  - Collector performance metrics added.
     *  - All queries scoped to the date range for accuracy.
     *  - Efficient queries using DB aggregations, not PHP loops.
     */
    public function admin(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        // Date range: default = last 30 days, overridable by query params
        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subDays(30)->startOfDay();

        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        // ── Core stats ────────────────────────────────────────────────
        $totalBins = WasteBin::count();
        $fullBins = WasteBin::where('fill_level', '>=', 85)->count();
        $damagedBins = WasteBin::where('status', 'damaged')->count();
        $activeCollectors = User::collectors()->where('status', 'active')->count();
        $pendingReports = Report::where('status', 'pending')->count();
        $totalCitizens = User::citizens()->count();
        $totalZones = Zone::where('status', 'active')->count();

        // Flag overdue work dynamically for administrator attention. Keep task
        // state unchanged so a collector or administrator can review it first.
        $overdueTaskQuery = CollectionTask::query()
            ->whereIn('status', ['pending', 'assigned', 'in_progress'])
            ->where(function ($query): void {
                $query->whereDate('scheduled_date', '<', today())
                    ->orWhere(function ($todayQuery): void {
                        $todayQuery->whereDate('scheduled_date', today())
                            ->whereNotNull('scheduled_time')
                            ->whereTime('scheduled_time', '<', now()->format('H:i:s'));
                    });
            });
        $overdueTaskCount = (clone $overdueTaskQuery)->count();
        $overdueTasks = (clone $overdueTaskQuery)
            ->with(['collector:id,first_name,last_name', 'bin:id,bin_code', 'route:id,name'])
            ->orderBy('scheduled_date')->orderBy('scheduled_time')->limit(100)
            ->get(['id', 'scheduled_date', 'scheduled_time', 'collector_id', 'bin_id', 'route_id', 'status'])
            ->map(fn (CollectionTask $task): array => [
                'task_id' => $task->id,
                'scheduled_date' => $task->scheduled_date?->toDateString(),
                'scheduled_time' => $task->scheduled_time,
                'bin_code' => $task->bin?->bin_code,
                'collector' => trim(($task->collector?->first_name ?? '').' '.($task->collector?->last_name ?? '')),
                'route' => $task->route?->name,
                'status' => $task->status,
            ]);

        // ── Collections in date range ─────────────────────────────────
        $legacyFrom = $from->copy();
        $legacyTo = $to->copy();
        if (DB::getDriverName() === 'sqlite') {
            $legacyFrom->utc();
            $legacyTo->utc();
        }
        $collectionPeriod = function ($query) use ($from, $to, $legacyFrom, $legacyTo): void {
            $query->where(function ($range) use ($from, $to, $legacyFrom, $legacyTo): void {
                $range->whereBetween($this->dayColumn('collection_day'), [$from->toDateString(), $to->toDateString()])
                    ->orWhere(function ($legacy) use ($legacyFrom, $legacyTo): void {
                        $legacy->whereNull('collection_day')->whereBetween('collected_at', [$legacyFrom, $legacyTo]);
                    });
            });
        };
        $collectionsInRange = Collection::query();
        $collectionPeriod($collectionsInRange);

        $collectionCount = (clone $collectionsInRange)->count();
        $totalWeightKg = (clone $collectionsInRange)->sum('waste_weight_kg');

        // ── Monthly trend for last 6 months ──────────────────────────
        $monthExpression = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', collected_at)"
            : "DATE_FORMAT(collected_at, '%Y-%m')";

        $collectionTrend = Collection::select(
            DB::raw("{$monthExpression} AS month"),
            DB::raw('COUNT(*) AS total'),
            DB::raw('SUM(waste_weight_kg) AS total_weight_kg')
        )
            ->whereDate('collected_at', '>=', now()->subMonths(6))
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        // ── Waste type breakdown ──────────────────────────────────────
        $wasteTypes = Collection::select(
            'waste_type',
            DB::raw('COUNT(*) AS count'),
            DB::raw('SUM(waste_weight_kg) AS total_weight_kg')
        )
            ->whereIn('id', (clone $collectionsInRange)->select('id'))
            ->groupBy('waste_type')
            ->get();

        // ── Zone bin fill averages ────────────────────────────────────
        $zoneFills = WasteBin::select(
            'zone_id',
            DB::raw('AVG(fill_level) AS avg_fill'),
            DB::raw('COUNT(*) AS bin_count'),
            DB::raw('SUM(CASE WHEN fill_level >= 85 THEN 1 ELSE 0 END) AS full_count')
        )
            ->with('zone:id,name')
            ->groupBy('zone_id')
            ->get();

        // ── Collector performance metrics ─────────────────────────────
        $collectorPerf = User::collectors()
            ->where('status', 'active')
            ->with('zone:id,name')
            ->withCount([
                'collections as collections_in_range' => $collectionPeriod,
            ])
            ->orderByDesc('collections_in_range')
            ->limit(10)
            ->get(['id', 'first_name', 'last_name', 'zone_id']);

        // ── Report breakdown ─────────────────────────────────────────
        $reportStats = Report::select(
            'status',
            DB::raw('COUNT(*) AS count')
        )
            ->groupBy('status')
            ->pluck('count', 'status');

        return response()->json([
            'date_range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'stats' => [
                'total_bins' => $totalBins,
                'full_bins' => $fullBins,
                'damaged_bins' => $damagedBins,
                'active_collectors' => $activeCollectors,
                'pending_reports' => $pendingReports,
                'overdue_tasks' => $overdueTaskCount,
                'total_citizens' => $totalCitizens,
                'total_zones' => $totalZones,
                'collections_in_range' => $collectionCount,
                'total_weight_kg' => round((float) $totalWeightKg, 2),
            ],
            'report_breakdown' => $reportStats,
            'collection_trend' => $collectionTrend,
            'waste_types' => $wasteTypes,
            'overdue_tasks' => $overdueTasks,
            'zone_fills' => $zoneFills,
            'collector_performance' => $collectorPerf,
        ]);
    }

    // ════════════════════════════════════════════════════════════════════
    //  COLLECTOR DASHBOARD  (role:collector enforced by route middleware)
    // ════════════════════════════════════════════════════════════════════

    /** Paginated collection history for the current collector. */
    public function collectorHistory(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $query = Collection::where('collector_id', $request->user()->id)
            ->with(['bin:id,bin_code,location_description', 'task:id,scheduled_date', 'route:id,name']);

        if (! empty($filters['from']) || ! empty($filters['to'])) {
            $query->where(function ($range) use ($filters): void {
                $range->where(function ($days) use ($filters): void {
                    $days->whereNotNull('collection_day');
                    if (! empty($filters['from'])) {
                        $days->where($this->dayColumn('collection_day'), '>=', $filters['from']);
                    }
                    if (! empty($filters['to'])) {
                        $days->where($this->dayColumn('collection_day'), '<=', $filters['to']);
                    }
                })->orWhere(function ($legacy) use ($filters): void {
                    $legacy->whereNull('collection_day');
                    if (! empty($filters['from'])) {
                        $start = Carbon::parse($filters['from'])->startOfDay();
                        if (DB::getDriverName() === 'sqlite') {
                            $start->utc();
                        }
                        $legacy->where('collected_at', '>=', $start);
                    }
                    if (! empty($filters['to'])) {
                        $end = Carbon::parse($filters['to'])->addDay()->startOfDay();
                        if (DB::getDriverName() === 'sqlite') {
                            $end->utc();
                        }
                        $legacy->where('collected_at', '<', $end);
                    }
                });
            });
        }

        return response()->json($query->orderByDesc('collected_at')->orderByDesc('id')->paginate(25));
    }

    /**
     * GET /api/dashboard/collector
     *
     * Corrections applied:
     *  - Returns actual task completion statistics.
     *  - Includes today's collected vs remaining bin counts.
     *  - Returns recent collection history for the history tab.
     */
    public function collector(): JsonResponse
    {
        $collector = request()->user();

        // Return every active route assigned to the collector. The legacy `route`
        // field remains the first route for clients that have not adopted the selector.
        $routes = CollectionRoute::where('assigned_collector_id', $collector->id)
            ->where('status', 'active')
            ->with(['bins' => fn ($q) => $q->orderBy('route_bins.sequence')])
            ->orderBy('id')
            ->get();
        $route = $routes->first();

        $localDay = today();
        $legacyRangeStart = $localDay->copy()->startOfDay();
        $legacyRangeEnd = $localDay->copy()->endOfDay();
        if (DB::getDriverName() === 'sqlite') {
            $legacyRangeStart->utc();
            $legacyRangeEnd->utc();
        }

        // Today's counts use the Kombolcha calendar date, not the UTC date.
        $todayCollections = Collection::where('collector_id', $collector->id)
            ->where(function ($query) use ($localDay, $legacyRangeStart, $legacyRangeEnd): void {
                $query->whereDate('collection_day', $localDay->toDateString())
                    ->orWhere(function ($legacyQuery) use ($legacyRangeStart, $legacyRangeEnd): void {
                        $legacyQuery->whereNull('collection_day')
                            ->whereBetween('collected_at', [$legacyRangeStart, $legacyRangeEnd]);
                    });
            })
            ->count();

        // Bins on route that have already been collected today
        $binsCollectedToday = [];
        if ($route) {
            $binsCollectedToday = Collection::where('collector_id', $collector->id)
                ->where(function ($query) use ($localDay, $legacyRangeStart, $legacyRangeEnd): void {
                    $query->whereDate('collection_day', $localDay->toDateString())
                        ->orWhere(function ($legacyQuery) use ($legacyRangeStart, $legacyRangeEnd): void {
                            $legacyQuery->whereNull('collection_day')
                                ->whereBetween('collected_at', [$legacyRangeStart, $legacyRangeEnd]);
                        });
                })
                ->pluck('bin_id')
                ->toArray();
        }

        // Last 30 collections for history tab
        $recentCollections = Collection::where('collector_id', $collector->id)
            ->with('bin:id,bin_code,location_description')
            ->latest('collected_at')
            ->limit(30)
            ->get();

        // All-time stats
        $totalCollections = Collection::where('collector_id', $collector->id)->count();
        $totalWeightKg = Collection::where('collector_id', $collector->id)
            ->sum('waste_weight_kg');

        $routeBins = $route ? count($route->bins) : 0;
        // Progress is measured against the route: collections of bins that are not on the route
        // (e.g. ad-hoc tasks) must not make the route look finished.
        $routeBinIds = $route ? $route->bins->pluck('id')->all() : [];
        $collectedOnRoute = count(array_intersect($routeBinIds, $binsCollectedToday));
        $remaining = max(0, $routeBins - $collectedOnRoute);

        return response()->json([
            'route' => $route,
            'routes' => $routes,
            'today_collections' => $todayCollections,
            'bins_collected_today' => $binsCollectedToday,
            'remaining_today' => $remaining,
            'recent_collections' => $recentCollections,
            'stats' => [
                'total_collections' => $totalCollections,
                'total_weight_kg' => round((float) $totalWeightKg, 2),
                'route_bins' => $routeBins,
                'today_progress_pct' => $routeBins > 0
                    ? round(($collectedOnRoute / $routeBins) * 100)
                    : 0,
            ],
        ]);
    }

    // ════════════════════════════════════════════════════════════════════
    //  CITIZEN DASHBOARD  (role:citizen enforced by route middleware)
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/dashboard/citizen
     *
     * Corrections applied:
     *  - Nearby bins now use the zone FK (zone_id) instead of fragile
     *    zone-name LIKE matching, which was unreliable.
     *  - Falls back to all bins if citizen's zone is not set or not found.
     */
    public function citizen(): JsonResponse
    {
        $citizen = request()->user();

        $reports = Report::where('citizen_id', $citizen->id)
            ->with('assignedStaff:id,first_name,last_name')
            ->latest()
            ->limit(5)
            ->get();

        $zone = $citizen->zone;

        $nearbyBinsQuery = WasteBin::orderBy('fill_level', 'desc')->limit(8);

        // Same rule as GET /bins: a citizen only sees bins in their own zone, and none without a zone.
        $zone
            ? $nearbyBinsQuery->where('zone_id', $zone->id)
            : $nearbyBinsQuery->whereRaw('1 = 0');

        $nearbyBins = $nearbyBinsQuery->get(['id', 'bin_code', 'location_description', 'fill_level', 'status', 'waste_type', 'latitude', 'longitude', 'zone_id']);

        $nextPickup = null;
        if ($citizen->zone_id) {
            $dayNumbers = ['sunday' => 0, 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6];
            $now = now();
            $upcomingSchedules = Schedule::where('zone_id', $citizen->zone_id)
                ->where('is_active', true)
                ->with('zone:id,name')
                ->get()
                ->map(function (Schedule $schedule) use ($dayNumbers, $now): array {
                    $daysAway = ($dayNumbers[$schedule->day_of_week] - $now->dayOfWeek + 7) % 7;
                    $pickup = $now->copy()->startOfDay()->addDays($daysAway);
                    [$hour, $minute] = array_map('intval', explode(':', substr((string) $schedule->pickup_time, 0, 5)));
                    $pickup->setTime($hour, $minute);
                    if ($pickup->lessThanOrEqualTo($now)) {
                        $pickup->addWeek();
                    }

                    return ['schedule' => $schedule, 'pickup' => $pickup];
                })
                ->sortBy(fn (array $item): int => $item['pickup']->getTimestamp());

            if ($upcomingSchedules->isNotEmpty()) {
                $next = $upcomingSchedules->first();
                $nextPickup = [
                    'date' => $next['pickup']->toDateString(),
                    'time' => $next['pickup']->format('g:i A'),
                    'zone' => $next['schedule']->zone?->name,
                ];
            }
        }

        return response()->json([
            'reports' => $reports,
            'nearby_bins' => $nearbyBins,
            'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
            'next_pickup' => $nextPickup,
        ]);
    }
}
