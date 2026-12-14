<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmLead extends Model
{
    public const STATUSES = [
        'new',
        'called',
        'interested',
        'follow_up',
        'no_answer',
        'not_interested',
        'converted',
    ];

    protected $fillable = [
        'name',
        'phone',
        'email',
        'city',
        'course_interest',
        'course_id',
        'source',
        'status',
        'assigned_to',
        'assigned_name',
        'call_count',
        'last_called_at',
        'next_follow_up_at',
        'notes',
        'call_logs_json',
        'converted_user_id',
        'converted_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'call_count' => 'integer',
            'last_called_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'converted_at' => 'datetime',
            'call_logs_json' => 'array',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function convertedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function seedDefaultsIfEmpty(): void
    {
        if (static::query()->count() > 0) {
            return;
        }

        static::query()->insert([
            [
                'name' => 'Aarav Sharma',
                'phone' => '+91 98765 43210',
                'email' => 'aarav.sharma@example.com',
                'city' => 'Dharamshala',
                'course_interest' => 'Laravel 11 Mastery',
                'source' => 'instagram',
                'status' => 'interested',
                'assigned_name' => 'Riya',
                'call_count' => 2,
                'last_called_at' => now()->subHours(3),
                'next_follow_up_at' => now()->addDay(),
                'notes' => 'Interested in evening cohort, asked for fee breakdown.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Sneha Thakur',
                'phone' => '+91 98160 11223',
                'email' => 'sneha.thakur@example.com',
                'city' => 'Kangra',
                'course_interest' => 'Web Development',
                'source' => 'website',
                'status' => 'follow_up',
                'assigned_name' => 'Karan',
                'call_count' => 1,
                'last_called_at' => now()->subDay(),
                'next_follow_up_at' => now(),
                'notes' => 'Callback requested after 5 PM today.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Vikram Negi',
                'phone' => '+91 94180 99887',
                'email' => 'vikram.negi@example.com',
                'city' => 'Shimla',
                'course_interest' => 'Data Science',
                'source' => 'csv_import',
                'status' => 'new',
                'assigned_name' => 'Riya',
                'call_count' => 0,
                'last_called_at' => null,
                'next_follow_up_at' => null,
                'notes' => 'Fresh lead from campus webinar CSV.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Manish Verma',
                'phone' => '+91 97360 44556',
                'email' => 'manish.verma@example.com',
                'city' => 'Mandi',
                'course_interest' => 'Mobile Development',
                'source' => 'referral',
                'status' => 'not_interested',
                'assigned_name' => 'Karan',
                'call_count' => 2,
                'last_called_at' => now()->subDays(2),
                'next_follow_up_at' => null,
                'notes' => 'Already joined another institute this semester.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
