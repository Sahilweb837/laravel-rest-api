<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmBackup extends Model
{
    protected $fillable = [
        'backup_type',
        'label',
        'file_path',
        'record_count',
        'file_size_bytes',
        'payload_json',
        'sql_content',
        'created_by',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'record_count' => 'integer',
            'file_size_bytes' => 'integer',
            'payload_json' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
