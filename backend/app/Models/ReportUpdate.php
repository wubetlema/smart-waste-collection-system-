<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportUpdate extends Model
{
    public $timestamps = false;  // only created_at

    protected $fillable = [
        'report_id', 'updated_by', 'old_status', 'new_status', 'notes',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    // ── Relationships ────────────────────────────────────────────────

    public function report()
    {
        return $this->belongsTo(Report::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
