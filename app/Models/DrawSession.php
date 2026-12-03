<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DrawSession extends Model
{
    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'settings_snapshot' => 'array', 'prize_snapshot' => 'array',
            'candidate_ids' => 'array', 'exposed_pages' => 'array',
            'started_at' => 'immutable_datetime', 'spin_at' => 'immutable_datetime',
            'reveal_at' => 'immutable_datetime', 'next_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime', 'stopped' => 'boolean',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(DrawResult::class, 'session_id');
    }
}
