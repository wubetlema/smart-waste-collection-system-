<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Report extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'citizen_id', 'bin_id', 'zone_id',
        'issue_type', 'priority', 'location_description',
        'description', 'photo_path', 'status',
        'assigned_to', 'resolution_notes', 'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    /** The storage path is an internal detail; photos are served through GET /reports/{id}/photo. */
    protected $hidden = ['photo_path'];

    protected $appends = ['has_photo'];

    public function getHasPhotoAttribute(): bool
    {
        return ! empty($this->attributes['photo_path'] ?? null);
    }

    public function citizen()
    {
        return $this->belongsTo(User::class, 'citizen_id');
    }

    public function bin()
    {
        return $this->belongsTo(WasteBin::class, 'bin_id');
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function assignedStaff()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function updates()
    {
        return $this->hasMany(ReportUpdate::class);
    }

    public function assignments()
    {
        return $this->hasMany(ReportAssignment::class);
    }
}
