<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportAssignment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'report_id', 'previous_collector_id', 'collector_id', 'assigned_by',
        'previous_collector_name', 'collector_name',
    ];

    protected $casts = ['created_at' => 'datetime'];

    public function administrator()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
