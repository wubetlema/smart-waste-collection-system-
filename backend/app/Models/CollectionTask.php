<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class CollectionTask extends Model
{
    use HasFactory;

    protected $fillable = [
        'route_id', 'bin_id', 'collector_id',
        'scheduled_date', 'scheduled_time',
        'status', 'started_at', 'completed_at', 'notes',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (CollectionTask $task): void {
            if (! $task->isDirty('status')) {
                return;
            }

            if ($task->status === 'completed' && ! $task->collection()->exists()) {
                throw new LogicException('A task can only be completed after its collection record is created.');
            }
            if ($task->status === 'missed' && $task->collection()->exists()) {
                throw new LogicException('A task with a collection record cannot be marked missed.');
            }
        });
    }

    // ── Relationships ────────────────────────────────────────────────

    public function route()
    {
        return $this->belongsTo(CollectionRoute::class, 'route_id');
    }

    public function bin()
    {
        return $this->belongsTo(WasteBin::class, 'bin_id');
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    public function collection()
    {
        return $this->hasOne(Collection::class, 'task_id');
    }

    // ── Scopes ───────────────────────────────────────────────────────

    public function scopeToday($query)
    {
        return $query->whereDate('scheduled_date', today());
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeForCollector($query, int $collectorId)
    {
        return $query->where('collector_id', $collectorId);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    public function isTerminal(): bool
    {
        return in_array($this->status, ['completed', 'missed', 'cancelled'], true);
    }

    public function markStarted(): void
    {
        $this->update(['status' => 'in_progress', 'started_at' => now()]);
    }

    public function markCompleted(?string $notes = null): void
    {
        $this->update([
            'status' => 'completed',
            'completed_at' => now(),
            'notes' => $notes ?? $this->notes,
        ]);
    }

    public function markMissed(?string $notes = null): void
    {
        $this->update([
            'status' => 'missed',
            'notes' => $notes ?? $this->notes,
        ]);
    }
}
