<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /** Ethiopian mobile: +2519XXXXXXXX / 09XXXXXXXX (also 7XXXXXXXX series). */
    public const PHONE_RULE = '/^(\+251|0)[97][0-9]{8}$/';

    /** Strip spaces, dashes and parentheses so "+251 911-000 001" validates and is stored consistently. */
    public static function normalizePhone(mixed $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        return preg_replace('/[\s\-()]/', '', (string) $phone);
    }

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'role',
        'zone_id',
        'password',
        'status',
        'profile_photo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    // ===== ACCESSORS =====
    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    // ===== SCOPES =====
    public function scopeAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    public function scopeCollectors($query)
    {
        return $query->where('role', 'collector');
    }

    public function scopeCitizens($query)
    {
        return $query->where('role', 'citizen');
    }

    // ===== RELATIONSHIPS =====
    public function reports()
    {
        return $this->hasMany(Report::class, 'citizen_id');
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function assignedRoutes()
    {
        return $this->hasMany(CollectionRoute::class, 'assigned_collector_id');
    }

    public function collections()
    {
        return $this->hasMany(Collection::class, 'collector_id');
    }

    public function collectionTasks()
    {
        return $this->hasMany(CollectionTask::class, 'collector_id');
    }

    /** The app's own notifications table (the Notifiable trait's notifications() is Laravel's). */
    public function inAppNotifications()
    {
        return $this->hasMany(Notification::class);
    }
}
