<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DisposalCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DisposalCenterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DisposalCenter::with('zone:id,name');
        if ($request->user()->role !== 'admin') {
            $query->where('status', 'active');
        }

        return response()->json(['data' => $this->withCapacityMetrics($query->orderBy('name')->get())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $center = DisposalCenter::create($data);
        AuditLog::record('disposal_center.created', $center, "Created disposal center {$center->name}.", [], $center->only([
            'name', 'code', 'address', 'zone_id', 'capacity_tons', 'status',
        ]));

        return response()->json(['message' => 'Disposal center created.', 'data' => $this->withCapacityMetrics(collect([$center->load('zone:id,name')]))->first()], 201);
    }

    public function update(Request $request, DisposalCenter $center): JsonResponse
    {
        $data = $this->validated($request, true, $center);
        $oldValues = $center->only(array_keys($data));
        $center->update($data);
        AuditLog::record('disposal_center.updated', $center, "Updated disposal center {$center->name}.", $oldValues, $center->only(array_keys($data)));

        return response()->json(['message' => 'Disposal center updated.', 'data' => $this->withCapacityMetrics(collect([$center->fresh()->load('zone:id,name')]))->first()]);
    }

    public function destroy(DisposalCenter $center): JsonResponse
    {
        return DB::transaction(function () use ($center): JsonResponse {
            // Transfer recording locks this same center before inserting.
            $locked = DisposalCenter::lockForUpdate()->findOrFail($center->id);
            if ($locked->transfers()->exists()) {
                return response()->json(['message' => 'A center with transfer history cannot be deleted. Deactivate it instead.'], 409);
            }
            AuditLog::record('disposal_center.deleted', $locked, "Deleted disposal center {$locked->name}.", $locked->only([
                'name', 'code', 'address', 'zone_id', 'capacity_tons', 'status',
            ]));
            $locked->delete();

            return response()->json(['message' => 'Disposal center deleted.']);
        });
    }

    private function validated(Request $request, bool $partial = false, ?DisposalCenter $center = null): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:255'],
            'code' => [$required, 'string', 'max:255', 'unique:disposal_centers,code'.($center ? ','.$center->id : '')],
            'address' => [$required, 'string', 'max:255'],
            'zone_id' => ['sometimes', 'nullable', 'exists:zones,id'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'capacity_tons' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'status' => ['sometimes', 'in:active,inactive'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
    }

    /** Add transfer totals and capacity indicators without making one query per center. */
    private function withCapacityMetrics(Collection $centers): Collection
    {
        if ($centers->isEmpty()) {
            return $centers;
        }

        $receivedKg = DB::table('waste_transfers')
            ->whereIn('disposal_center_id', $centers->pluck('id'))
            ->select('disposal_center_id', DB::raw('SUM(weight_kg) AS total_kg'))
            ->groupBy('disposal_center_id')
            ->pluck('total_kg', 'disposal_center_id');

        return $centers->map(function (DisposalCenter $center) use ($receivedKg): DisposalCenter {
            $totalKg = (float) ($receivedKg[$center->id] ?? 0);
            $capacityTons = $center->capacity_tons === null ? null : (float) $center->capacity_tons;
            $receivedTons = $totalKg / 1000;
            $utilization = $capacityTons === null
                ? null
                : ($capacityTons > 0
                    ? round(($receivedTons / $capacityTons) * 100, 1)
                    : ($totalKg > 0 ? 100.0 : 0.0));

            $center->setAttribute('total_waste_received_kg', round($totalKg, 2));
            $center->setAttribute('remaining_capacity_tons', $capacityTons === null
                ? null : round(max(0, $capacityTons - $receivedTons), 2));
            $center->setAttribute('capacity_utilization_percent', $utilization);
            $center->setAttribute('capacity_status', $utilization === null
                ? 'unlimited'
                : ($utilization >= 100 ? 'exceeded' : ($utilization >= 80 ? 'approaching' : 'normal')));

            return $center;
        });
    }
}
