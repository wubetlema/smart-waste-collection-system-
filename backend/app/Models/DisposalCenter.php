<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisposalCenter extends Model
{
    protected $fillable = [
        'name', 'code', 'address', 'zone_id', 'latitude', 'longitude',
        'capacity_tons', 'status', 'notes',
    ];

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function transfers()
    {
        return $this->hasMany(WasteTransfer::class);
    }
}
