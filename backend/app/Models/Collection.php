<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class Collection extends Model
{
    use HasFactory;

    protected $fillable = [
        'bin_id', 'collector_id', 'route_id', 'task_id', 'vehicle_id',
        'vehicle_code_snapshot', 'vehicle_plate_snapshot',
        'idempotency_key',
        'fill_level_at_collection', 'waste_weight_kg',
        'waste_type', 'notes', 'collected_at', 'collection_day',
    ];

    protected $casts = [
        'collected_at' => 'datetime',
        'collection_day' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (Collection $collection): void {
            if ($collection->vehicle_id && (! $collection->vehicle_code_snapshot || ! $collection->vehicle_plate_snapshot)) {
                $vehicle = Vehicle::query()->select(['id', 'vehicle_code', 'plate_number'])->find($collection->vehicle_id);
                if ($vehicle) {
                    $collection->vehicle_code_snapshot ??= $vehicle->vehicle_code;
                    $collection->vehicle_plate_snapshot ??= $vehicle->plate_number;
                }
            }

            if (! $collection->task_id) {
                return;
            }

            $task = CollectionTask::find($collection->task_id);
            if (! $task || $task->status !== 'in_progress'
                || $task->bin_id !== (int) $collection->bin_id
                || $task->collector_id !== (int) $collection->collector_id
                || $task->route_id !== (int) $collection->route_id) {
                throw new LogicException('The collection must match an in-progress task bin, route, and collector.');
            }
        });
    }

    public function bin()
    {
        return $this->belongsTo(WasteBin::class, 'bin_id');
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    public function route()
    {
        return $this->belongsTo(CollectionRoute::class, 'route_id');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function task()
    {
        return $this->belongsTo(CollectionTask::class, 'task_id');
    }

    public function transfer()
    {
        return $this->hasOne(WasteTransfer::class);
    }
}
