<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentConfigOverride extends Model
{
    protected $fillable = ['agent_id', 'overrides'];

    protected function casts(): array
    {
        return ['overrides' => 'array'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
