<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VehicleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Vehicle::with([
            'assignedRoute:id,name',
            'assignedCollector:id,first_name,last_name',
        ])->latest()->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->validateCollector($data['assigned_collector_id'] ?? null);

        try {
            $vehicle = DB::transaction(function () use ($data): Vehicle {
                $vehicle = Vehicle::create([...$data, 'vehicle_code' => 'TMP-'.Str::random(16)]);
                $vehicle->update(['vehicle_code' => 'VEH-'.str_pad((string) $vehicle->id, 3, '0', STR_PAD_LEFT)]);
                if ($vehicle->assigned_route_id || $vehicle->assigned_collector_id) {
                    $this->recordAssignment($vehicle);
                }

                return $vehicle;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'A vehicle with that plate number already exists.'], 409);
        }

        AuditLog::record('vehicle.created', $vehicle, "Created vehicle {$vehicle->vehicle_code}.", [], $vehicle->only([
            'vehicle_code', 'plate_number', 'vehicle_type', 'capacity_liters', 'status', 'assigned_route_id', 'assigned_collector_id',
        ]));

        return response()->json(['message' => 'Vehicle created.', 'data' => $vehicle->load('assignedRoute', 'assignedCollector')], 201);
    }

    public function update(Request $request, Vehicle $vehicle): JsonResponse
    {
        $data = $this->validated($request, true);
        $this->validateCollector($data['assigned_collector_id'] ?? null);
        try {
            $vehicle = DB::transaction(function () use ($vehicle, $data): Vehicle {
                $locked = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
                $oldValues = $locked->only(array_keys($data));
                $oldAssignment = [(string) $locked->assigned_route_id, (string) $locked->assigned_collector_id];
                $locked->update($data);
                if ($oldAssignment !== [(string) $locked->assigned_route_id, (string) $locked->assigned_collector_id]) {
                    $this->recordAssignment($locked);
                }
                AuditLog::record('vehicle.updated', $locked, "Updated vehicle {$locked->vehicle_code}.", $oldValues, $locked->only(array_keys($data)));

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'A vehicle with that plate number already exists.'], 409);
        }

        return response()->json(['message' => 'Vehicle updated.', 'data' => $vehicle->fresh()->load('assignedRoute', 'assignedCollector')]);
    }

    public function destroy(Vehicle $vehicle): JsonResponse
    {
        return DB::transaction(function () use ($vehicle): JsonResponse {
            $locked = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
            if ($locked->maintenanceRecords()->exists() || $locked->assignmentRecords()->exists()) {
                return response()->json(['message' => 'Vehicles with history cannot be deleted. Retire the vehicle instead.'], 409);
            }
            AuditLog::record('vehicle.deleted', $locked, "Deleted vehicle {$locked->vehicle_code}.", $locked->only([
                'vehicle_code', 'plate_number', 'status', 'assigned_route_id', 'assigned_collector_id',
            ]));
            $locked->delete();

            return response()->json(['message' => 'Vehicle deleted.']);
        });
    }

    public function history(Vehicle $vehicle): JsonResponse
    {
        return response()->json([
            'maintenance' => $vehicle->maintenanceRecords()->orderByDesc('serviced_on')->orderByDesc('id')->get(),
            'assignments' => $vehicle->assignmentRecords()->latest('id')->get(),
        ]);
    }

    public function maintenance(Request $request, Vehicle $vehicle): JsonResponse
    {
        $data = $request->validate([
            'serviced_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'service_type' => ['required', 'string', 'max:100'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'cost_etb' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'description' => ['required', 'string', 'max:4000'],
            'next_service_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:serviced_on'],
        ]);

        return DB::transaction(function () use ($request, $vehicle, $data): JsonResponse {
            $locked = Vehicle::lockForUpdate()->findOrFail($vehicle->id);
            $record = $locked->maintenanceRecords()->create([...$data, 'recorded_by' => $request->user()->id]);
            if (! $locked->last_maintenance_date || $record->serviced_on->gte($locked->last_maintenance_date)) {
                $locked->update(['last_maintenance_date' => $data['serviced_on'], 'next_maintenance_date' => $data['next_service_on'] ?? null]);
            }
            AuditLog::record('vehicle.maintenance_recorded', $locked, "Recorded maintenance for {$locked->vehicle_code}.", [], $record->only([
                'serviced_on', 'service_type', 'odometer_km', 'cost_etb', 'next_service_on',
            ]));

            return response()->json(['message' => 'Maintenance recorded.', 'data' => $record], 201);
        });
    }

    private function recordAssignment(Vehicle $vehicle): void
    {
        $vehicle->load('assignedRoute', 'assignedCollector');
        $vehicle->assignmentRecords()->create([
            'assigned_by' => auth()->id(),
            'route_id' => $vehicle->assigned_route_id,
            'collector_id' => $vehicle->assigned_collector_id,
            'route_name' => $vehicle->assignedRoute?->name,
            'collector_name' => $vehicle->assignedCollector?->full_name,
        ]);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'plate_number' => [$required, 'string', 'max:20', 'unique:vehicles,plate_number'.($partial ? ','.$request->route('vehicle')->id : '')],
            'vehicle_type' => [$required, 'in:truck,pickup,motorcycle,compactor,other'],
            'capacity_liters' => [$required, 'integer', 'min:0', 'max:100000'],
            'status' => ['sometimes', 'in:active,maintenance,retired,inactive'],
            'assigned_route_id' => ['sometimes', 'nullable', 'exists:collection_routes,id'],
            'assigned_collector_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'last_maintenance_date' => ['sometimes', 'nullable', 'date'],
            'next_maintenance_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
    }

    private function validateCollector(?int $collectorId): void
    {
        if ($collectorId !== null && ! User::whereKey($collectorId)->where('role', 'collector')->where('status', 'active')->exists()) {
            abort(422, 'Assigned user is not an active collector.');
        }
    }
}
