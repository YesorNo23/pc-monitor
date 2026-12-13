<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessTopSample extends Model
{
    public $timestamps = false;

    protected $fillable = ['agent_id', 'sampled_at', 'top_processes'];

    protected function casts(): array
    {
        return ['sampled_at' => 'immutable_datetime', 'top_processes' => 'array'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
