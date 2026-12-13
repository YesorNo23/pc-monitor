<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Services\AlertEvaluator;
use Illuminate\Console\Command;

class CheckOfflineAgents extends Command
{
    protected $signature = 'pc-monitor:check-offline';
    protected $description = 'Open alerts for agents that stopped reporting';

    public function handle(AlertEvaluator $alerts): int
    {
        Agent::query()->each(fn (Agent $agent) => $alerts->evaluateOffline($agent));
        return self::SUCCESS;
    }
}
