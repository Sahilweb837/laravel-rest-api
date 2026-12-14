<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentFeeTransaction extends Model
{
    protected $fillable = [
        'student_id',
        'admission_id',
        'receipt_number',
        'amount',
        'payment_mode',
        'payment_date',
        'fee_type',
        'notes',
        'collected_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date:Y-m-d',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(StudentAdmission::class, 'admission_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }
}
