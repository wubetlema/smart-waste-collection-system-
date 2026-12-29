<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleMaintenanceRecord extends Model
{
    protected $fillable = [
        'vehicle_id', 'recorded_by', 'serviced_on', 'service_type', 'odometer_km',
        'cost_etb', 'description', 'next_service_on',
    ];

    protected $casts = [
        'serviced_on' => 'date', 'next_service_on' => 'date', 'cost_etb' => 'decimal:2',
    ];
}
