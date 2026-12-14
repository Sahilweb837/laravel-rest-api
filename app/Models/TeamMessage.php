<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamMessage extends Model
{
    protected $fillable = [
        'channel_id',
        'user_id',
        'parent_id',
        'body',
        'attachment_path',
        'attachment_url',
        'attachment_name',
        'is_pinned',
        'is_edited',
        'edited_at',
        'reactions_json',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'is_edited' => 'boolean',
            'edited_at' => 'datetime',
            'reactions_json' => 'array',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(TeamChannel::class, 'channel_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(TeamMessage::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TeamMessage::class, 'parent_id');
    }
}
