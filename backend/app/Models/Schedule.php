<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'route_id', 'zone_id', 'day_of_week', 'pickup_time', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function route()
    {
        return $this->belongsTo(CollectionRoute::class, 'route_id');
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }
}
