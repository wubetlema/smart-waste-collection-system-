<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ZoneController extends Controller
{
    /**
     * GET /api/zones (public reference data for registration and dashboards).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Zone::query();
        // This route is public (registration needs it), so resolve the bearer token explicitly;
        // otherwise the default guard never sees the administrator and inactive zones stay hidden.
        if ($request->user('sanctum')?->role !== 'admin') {
            $query->where('status', 'active');
        }
        $zones = $query->orderBy('name')->get(['id', 'name', 'code', 'kebele', 'status']);

        return response()->json(['data' => $zones]);
    }

    /**
     * POST /api/zones  (admin only)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'unique:zones,code'],
            'kebele' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'coverage_area_km2' => ['nullable', 'numeric'],
            'population_estimate' => ['nullable', 'integer'],
        ]);

        $zone = Zone::create(array_merge($data, ['status' => 'active']));
        AuditLog::record('zone.created', $zone, "Created zone {$zone->name}.", [], $zone->only([
            'name', 'code', 'kebele', 'status', 'population_estimate',
        ]));

        return response()->json(['message' => 'Zone created.', 'data' => $zone], 201);
    }

    /**
     * PUT /api/zones/{zone}  (admin only)
     */
    public function update(Request $request, Zone $zone): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'kebele' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
            'population_estimate' => ['sometimes', 'integer'],
        ]);

        $oldValues = $zone->only(array_keys($data));
        $zone->update($data);
        AuditLog::record('zone.updated', $zone, "Updated zone {$zone->name}.", $oldValues, $zone->only(array_keys($data)));

        return response()->json(['message' => 'Zone updated.', 'data' => $zone->fresh()]);
    }
}
