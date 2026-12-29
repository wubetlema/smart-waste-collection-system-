<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WasteBin extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'bin_code', 'zone_id', 'location_description',
        'latitude', 'longitude', 'waste_type',
        'capacity_liters', 'fill_level', 'status',
        'last_collected_at', 'is_smart',
    ];

    protected $casts = [
        'last_collected_at' => 'datetime',
        'is_smart' => 'boolean',
    ];

    /**
     * Status transition rules on save.
     *
     * Rules:
     *  - damaged / inactive bins: fill level changes are recorded but status is NOT overridden.
     *  - active/full bins: status follows fill level automatically.
     *  - After collection (fill_level set to 0): status becomes active regardless of prior fill state.
     */
    protected static function booted(): void
    {
        static::saving(function (WasteBin $bin) {
            // Never override operational statuses with fill-level logic
            $protectedStatuses = ['damaged', 'inactive'];
            if (in_array($bin->status, $protectedStatuses, true)) {
                return; // Leave status alone
            }

            if ($bin->fill_level >= 85) {
                $bin->status = 'full';
            } elseif ($bin->status === 'full' && $bin->fill_level < 85) {
                $bin->status = 'active';
            }
        });
    }

    /**
     * Generate a unique bin code that won't collide even when bins have been deleted.
     */
    public static function generateBinCode(int $binId): string
    {
        return 'BIN-'.str_pad((string) $binId, 3, '0', STR_PAD_LEFT);
    }

    // ── Relationships ────────────────────────────────────────────────

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function collections()
    {
        return $this->hasMany(Collection::class, 'bin_id');
    }

    public function reports()
    {
        return $this->hasMany(Report::class, 'bin_id');
    }

    public function routes()
    {
        return $this->belongsToMany(CollectionRoute::class, 'route_bins', 'bin_id', 'route_id')
            ->withPivot('sequence')
            ->withTimestamps();
    }

    // ── Helpers ──────────────────────────────────────────────────────

    public function isFull(): bool
    {
        return $this->fill_level >= 85;
    }

    /**
     * Bins a user is allowed to see (used by both the list and the detail endpoint):
     *  - admin     → every bin
     *  - collector → bins on routes assigned to them that are active and not deleted
     *  - citizen   → bins in their registered zone (none when they have no zone)
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            'admin' => $query,
            'collector' => $query->whereIn('waste_bins.id', function ($sub) use ($user): void {
                $sub->select('route_bins.bin_id')
                    ->from('route_bins')
                    ->join('collection_routes', 'collection_routes.id', '=', 'route_bins.route_id')
                    ->where('collection_routes.assigned_collector_id', $user->id)
                    ->where('collection_routes.status', 'active')
                    ->whereNull('collection_routes.deleted_at');
            }),
            'citizen' => $user->zone_id
                ? $query->where('waste_bins.zone_id', $user->zone_id)
                : $query->whereRaw('1 = 0'),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function isOperational(): bool
    {
        return in_array($this->status, ['active', 'full'], true);
    }
}
