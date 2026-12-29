<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Zone extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'kebele', 'description',
        'coverage_area_km2', 'population_estimate', 'status',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function bins()
    {
        return $this->hasMany(WasteBin::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function reports()
    {
        return $this->hasMany(Report::class);
    }
}
