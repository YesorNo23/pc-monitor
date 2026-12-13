<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentConfigOverride;
use App\Models\GlobalSetting;

class AgentConfiguration
{
    public function effectiveFor(Agent $agent): array
    {
        $global = GlobalSetting::query()->find(1)?->agent_config
            ?? config('pc-monitor.default_agent_config');
        $overrides = AgentConfigOverride::query()
            ->where('agent_id', $agent->id)
            ->first()?->overrides ?? [];

        return array_replace($global, $overrides);
    }

    public function syncVersion(Agent $agent, array $config): bool
    {
        ksort($config);
        $hash = hash('sha256', json_encode($config, JSON_THROW_ON_ERROR));

        if ($agent->effective_config_hash !== $hash) {
            $agent->config_version = max(1, $agent->config_version + 1);
            $agent->effective_config_hash = $hash;
            $agent->save();
        }

        return true;
    }
}
