<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MetricSample extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'agent_id', 'sampled_at', 'cpu_idle', 'cpu_total', 'cpu_percent', 'memory_total',
        'memory_available', 'ram_percent', 'drives', 'disk_io', 'raw_metrics',
    ];

    protected function casts(): array
    {
        return [
            'sampled_at' => 'immutable_datetime',
            'cpu_percent' => 'float',
            'ram_percent' => 'float',
            'drives' => 'array',
            'disk_io' => 'array',
            'raw_metrics' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
