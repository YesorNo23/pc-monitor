<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessSnapshot extends Model
{
    protected $fillable = ['agent_id', 'sampled_at', 'processes'];

    protected function casts(): array
    {
        return ['sampled_at' => 'immutable_datetime', 'processes' => 'array'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
