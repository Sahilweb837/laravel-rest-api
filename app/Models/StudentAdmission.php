<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentAdmission extends Model
{
    protected $fillable = [
        'user_id',
        'roll_number',
        'guardian_name',
        'guardian_phone',
        'city',
        'address',
        'course_id',
        'batch_id',
        'admission_date',
        'fee_total',
        'fee_discount',
        'fee_paid',
        'installment_plan',
        'next_fee_due_date',
        'academic_status',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'admission_date' => 'date:Y-m-d',
            'next_fee_due_date' => 'date:Y-m-d',
            'fee_total' => 'decimal:2',
            'fee_discount' => 'decimal:2',
            'fee_paid' => 'decimal:2',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function feeTransactions(): HasMany
    {
        return $this->hasMany(StudentFeeTransaction::class, 'admission_id');
    }
}
