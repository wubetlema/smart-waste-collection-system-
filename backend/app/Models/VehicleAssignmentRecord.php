<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleAssignmentRecord extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'vehicle_id', 'assigned_by', 'route_id', 'collector_id', 'route_name', 'collector_name', 'event_type',
    ];

    protected $casts = ['created_at' => 'datetime'];
}
