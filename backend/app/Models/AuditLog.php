<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class AuditLog extends Model
{
    public $timestamps = false;  // only created_at, no updated_at

    protected $fillable = [
        'user_id', 'action', 'entity_type', 'entity_id',
        'description', 'old_values', 'new_values',
        'ip_address', 'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    // ── Relationship ─────────────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // ── Static factory ───────────────────────────────────────────────

    /**
     * Record a sensitive administrative action.
     *
     * Usage:
     *   AuditLog::record('report.resolved', $report, 'Report resolved by admin', $oldValues, $newValues);
     */
    public static function record(
        string $action,
        Model $entity,
        string $description = '',
        array $oldValues = [],
        array $newValues = []
    ): self {
        /** @var User|null $user */
        $user = auth()->user();
        $entityId = $entity->getKey();

        return static::create([
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => class_basename($entity),
            'entity_id' => is_numeric($entityId) ? $entityId : null,
            'description' => $description,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }
}
