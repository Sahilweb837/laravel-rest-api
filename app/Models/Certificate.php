<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    protected $fillable = [
        'user_id',
        'course_id',
        'enrollment_id',
        'issued_by',
        'certificate_number',
        'verification_code',
        'title',
        'grade',
        'score_percent',
        'issued_at',
        'expires_at',
        'status',
        'revoked_reason',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'score_percent' => 'decimal:2',
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
