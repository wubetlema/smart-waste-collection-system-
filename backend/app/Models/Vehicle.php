<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    use HasFactory;

    protected $fillable = [
        'vehicle_code', 'plate_number', 'vehicle_type',
        'capacity_liters', 'status',
        'assigned_route_id', 'assigned_collector_id',
        'last_maintenance_date', 'next_maintenance_date', 'notes',
    ];

    protected $casts = [
        'last_maintenance_date' => 'date',
        'next_maintenance_date' => 'date',
    ];

    // ── Relationships ────────────────────────────────────────────────

    public function assignedRoute()
    {
        return $this->belongsTo(CollectionRoute::class, 'assigned_route_id');
    }

    public function assignedCollector()
    {
        return $this->belongsTo(User::class, 'assigned_collector_id');
    }

    public function maintenanceRecords()
    {
        return $this->hasMany(VehicleMaintenanceRecord::class);
    }

    public function assignmentRecords()
    {
        return $this->hasMany(VehicleAssignmentRecord::class);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function needsMaintenance(): bool
    {
        return $this->next_maintenance_date !== null
            && $this->next_maintenance_date->isPast();
    }
}
