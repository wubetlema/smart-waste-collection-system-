<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CollectionRoute extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'description', 'assigned_collector_id',
        'total_distance_km', 'start_time', 'frequency', 'status',
    ];

    public function collector()
    {
        return $this->belongsTo(User::class, 'assigned_collector_id');
    }

    public function bins()
    {
        return $this->belongsToMany(WasteBin::class, 'route_bins', 'route_id', 'bin_id')
            ->withPivot('sequence')
            ->orderBy('route_bins.sequence')
            ->withTimestamps();
    }

    public function collections()
    {
        return $this->hasMany(Collection::class, 'route_id');
    }

    public function tasks()
    {
        return $this->hasMany(CollectionTask::class, 'route_id');
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class, 'route_id');
    }
}
