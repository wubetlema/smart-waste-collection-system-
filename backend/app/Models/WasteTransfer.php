<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WasteTransfer extends Model
{
    protected $fillable = [
        'collection_id', 'disposal_center_id', 'collector_id', 'weight_kg', 'delivered_at', 'notes',
        'collection_weight_kg', 'weight_difference_kg', 'weight_difference_percent', 'has_weight_discrepancy',
    ];

    protected $casts = [
        'weight_kg' => 'decimal:2',
        'delivered_at' => 'datetime',
        'collection_weight_kg' => 'decimal:2',
        'weight_difference_kg' => 'decimal:2',
        'weight_difference_percent' => 'decimal:2',
        'has_weight_discrepancy' => 'boolean',
    ];

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    public function disposalCenter()
    {
        return $this->belongsTo(DisposalCenter::class);
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'collector_id');
    }
}
