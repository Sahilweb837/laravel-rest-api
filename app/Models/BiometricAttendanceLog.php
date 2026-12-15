<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricAttendanceLog extends Model
{
    protected $fillable = [
        'device_id',
        'user_id',
        'device_user_id',
        'punch_time',
        'punch_type',
        'verify_mode',
        'sync_status',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'punch_time' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class, 'device_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
