<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamChannel extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'type',
        'icon',
        'is_archived',
        'dm_user_a',
        'dm_user_b',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TeamMessage::class, 'channel_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(TeamChannelMember::class, 'channel_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
