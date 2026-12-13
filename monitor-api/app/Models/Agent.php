<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Agent extends Model
{
    protected $fillable = [
        'agent_id', 'agent_name', 'agent_version', 'location', 'hostname', 'platform', 'arch',
        'cpu_cores', 'logged_user', 'ip', 'mac', 'interfaces', 'system_info', 'interval_seconds',
        'config_version', 'reported_config_version', 'config_synced_at', 'effective_config_hash',
        'health_disks', 'pending_reboot', 'last_reported_at',
    ];

    protected function casts(): array
    {
        return [
            'interfaces' => 'array',
            'system_info' => 'array',
            'health_disks' => 'array',
            'pending_reboot' => 'boolean',
            'last_reported_at' => 'immutable_datetime',
            'config_synced_at' => 'immutable_datetime',
        ];
    }

    public function metricSamples(): HasMany
    {
        return $this->hasMany(MetricSample::class);
    }

    public function processSnapshot(): HasOne
    {
        return $this->hasOne(ProcessSnapshot::class);
    }

    public function processTopSamples(): HasMany
    {
        return $this->hasMany(ProcessTopSample::class);
    }

    public function healthEvents(): HasMany
    {
        return $this->hasMany(HealthEvent::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function latestMetricSample(): HasOne
    {
        return $this->hasOne(MetricSample::class)->latestOfMany('sampled_at');
    }

    public function isOnline(): bool
    {
        $timeoutSeconds = max(15, $this->interval_seconds * 2);

        return $this->last_reported_at !== null
            && $this->last_reported_at->greaterThanOrEqualTo(now()->subSeconds($timeoutSeconds));
    }
}
