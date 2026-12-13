<?php

namespace App\Console\Commands;

use App\Models\HealthEvent;
use App\Models\MetricSample;
use App\Models\ProcessTopSample;
use Illuminate\Console\Command;

class PruneMonitorData extends Command
{
    protected $signature = 'pc-monitor:prune';

    protected $description = 'Remove PC Monitor history beyond the configured retention period';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) config('pc-monitor.retention_days', 15)));

        $metrics = MetricSample::query()->where('sampled_at', '<', $cutoff)->delete();
        $processes = ProcessTopSample::query()->where('sampled_at', '<', $cutoff)->delete();
        $events = HealthEvent::query()->where('received_at', '<', $cutoff)->delete();

        $this->info("Pruned {$metrics} metric samples, {$processes} process samples, and {$events} health events.");

        return self::SUCCESS;
    }
}
