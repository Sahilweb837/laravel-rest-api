<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BiometricDevice extends Model
{
    protected $fillable = [
        'name',
        'brand',
        'serial_number',
        'ip_address',
        'port',
        'protocol',
        'location',
        'api_key',
        'is_active',
        'auto_mark_attendance',
        'work_start_time',
        'late_grace_minutes',
        'last_heartbeat_at',
        'last_sync_at',
        'total_punches',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'is_active' => 'boolean',
            'auto_mark_attendance' => 'boolean',
            'late_grace_minutes' => 'integer',
            'total_punches' => 'integer',
            'last_heartbeat_at' => 'datetime',
            'last_sync_at' => 'datetime',
        ];
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(BiometricUserMapping::class, 'device_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BiometricAttendanceLog::class, 'device_id');
    }
}
