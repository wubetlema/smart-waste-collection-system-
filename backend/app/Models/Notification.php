<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    public $timestamps = false;  // only created_at

    protected $fillable = [
        'user_id', 'title', 'message', 'type',
        'entity_type', 'entity_id', 'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    // ── Relationships ────────────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // ── Scopes ───────────────────────────────────────────────────────

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    public function markAsRead(): void
    {
        if (! $this->read_at) {
            $this->update(['read_at' => now()]);
        }
    }

    /**
     * Send a notification to a user.
     *
     * Usage:
     *   Notification::send($citizen->id, 'Report Updated', 'Your report RPT-001 has been resolved.', 'report_update', $report);
     */
    public static function send(
        int $userId,
        string $title,
        string $message,
        string $type = 'system',
        ?Model $entity = null
    ): self {
        return static::create([
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
        ]);
    }
}
