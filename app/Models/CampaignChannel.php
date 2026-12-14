<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignChannel extends Model
{
    protected $fillable = [
        'channel',
        'provider',
        'is_active',
        'config_json',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'config_json' => 'array',
        ];
    }
}
