<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['agent_id', 'event_hash', 'log', 'provider', 'event_id', 'occurred_at', 'received_at', 'message'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
