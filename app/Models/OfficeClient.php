<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficeClient extends Model
{
    protected $fillable = [
        'company_name',
        'contact_name',
        'phone',
        'email',
        'service_type',
        'assigned_employee_id',
        'project_value',
        'paid_amount',
        'status',
        'next_followup_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'project_value' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'next_followup_date' => 'date:Y-m-d',
        ];
    }

    public function assignedEmployee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_employee_id');
    }
}
