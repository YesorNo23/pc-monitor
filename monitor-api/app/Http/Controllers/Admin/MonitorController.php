<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentConfigOverride;
use App\Models\Alert;
use App\Models\GlobalSetting;
use App\Services\AgentConfiguration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MonitorController extends Controller
{
    public function agents(Request $request): JsonResponse
    {
        $query = Agent::query()->with(['processSnapshot', 'latestMetricSample']);
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->trim().'%';
            $query->where(fn ($builder) => $builder
                ->where('agent_name', 'ilike', $term)
                ->orWhere('hostname', 'ilike', $term)
                ->orWhere('location', 'ilike', $term));
        }
        if ($request->filled('platform')) {
            $query->where('platform', $request->string('platform'));
        }

        $agents = $query->orderBy('agent_name')->get()->map(function (Agent $agent): array {
            return [
                'id' => $agent->id,
                'agent_id' => $agent->agent_id,
                'agent_name' => $agent->agent_name,
                'hostname' => $agent->hostname,
                'location' => $agent->location,
                'ip' => $agent->ip,
                'platform' => $agent->platform,
                'last_reported_at' => $agent->last_reported_at,
                'interval_seconds' => $agent->interval_seconds,
                'online' => $agent->isOnline(),
                'process_count' => count($agent->processSnapshot?->processes ?? []),
                'cpu_percent' => $agent->latestMetricSample?->cpu_percent,
                'ram_percent' => $agent->latestMetricSample?->ram_percent,
                'config_version' => $agent->config_version,
                'reported_config_version' => $agent->reported_config_version,
                'config_synced_at' => $agent->config_synced_at,
                'config_sync_status' => $agent->reported_config_version === $agent->config_version ? 'synced' : 'pending',
                'pending_reboot' => $agent->pending_reboot,
            ];
        });

        return response()->json(['data' => $agents]);
    }

    public function overview(): JsonResponse
    {
        $agents = Agent::query()->with('latestMetricSample')->get();
        $online = $agents->filter(fn (Agent $agent): bool => $agent->isOnline());
        $openAlerts = Alert::query()->whereIn('status', ['open', 'acknowledged']);
        $latestAlerts = (clone $openAlerts)->with('agent:id,agent_name,hostname,location')
            ->latest('last_seen_at')->limit(6)->get();
        $cpu = $agents->pluck('latestMetricSample.cpu_percent')->filter(fn ($value) => $value !== null);
        $ram = $agents->pluck('latestMetricSample.ram_percent')->filter(fn ($value) => $value !== null);

        return response()->json([
            'devices' => [
                'total' => $agents->count(),
                'online' => $online->count(),
                'offline' => $agents->count() - $online->count(),
            ],
            'alerts' => [
                'open' => (clone $openAlerts)->count(),
                'critical' => (clone $openAlerts)->where('severity', 'critical')->count(),
                'recent' => $latestAlerts,
            ],
            'averages' => [
                'cpu_percent' => $cpu->isEmpty() ? null : round($cpu->avg(), 1),
                'ram_percent' => $ram->isEmpty() ? null : round($ram->avg(), 1),
            ],
            'last_reported_at' => $agents->max('last_reported_at'),
        ]);
    }

    public function show(string $agentId): JsonResponse
    {
        $agent = Agent::query()->where('agent_id', $agentId)->firstOrFail();

        return response()->json([
            'data' => $agent->load('processSnapshot'),
            'online' => $agent->isOnline(),
            'latest_metrics' => $agent->metricSamples()->latest('sampled_at')->first(),
            'recent_metrics' => $agent->metricSamples()->latest('sampled_at')->limit(288)->get()->reverse()->values(),
            'top_processes' => $agent->processTopSamples()->latest('sampled_at')->limit(288)->get()->reverse()->values(),
            'health_events' => $agent->healthEvents()->latest('occurred_at')->limit(200)->get(),
            'alerts' => $agent->alerts()->latest('last_seen_at')->limit(30)->get(),
            'config_sync_status' => $agent->reported_config_version === $agent->config_version ? 'synced' : 'pending',
        ]);
    }

    public function globalConfig(): JsonResponse
    {
        $setting = GlobalSetting::query()->findOrFail(1);

        return response()->json([
            'data' => $setting->agent_config,
            'agent_api_key' => config('pc-monitor.agent_api_key'),
            'agent_api_key_configured' => (string) config('pc-monitor.agent_api_key') !== '',
            'retention_days' => (int) config('pc-monitor.retention_days'),
        ]);
    }

    public function updateGlobalConfig(Request $request): JsonResponse
    {
        $config = $this->validatedConfig($request);

        $setting = DB::transaction(function () use ($config): GlobalSetting {
            $setting = GlobalSetting::query()->findOrFail(1);
            $setting->agent_config = $config;
            $setting->save();

            return $setting;
        });

        return response()->json(['data' => $setting->agent_config]);
    }

    public function updateAgentConfig(Request $request, string $agentId, AgentConfiguration $configuration): JsonResponse
    {
        $agent = Agent::query()->where('agent_id', $agentId)->firstOrFail();
        $overrides = $this->validatedConfig($request);

        AgentConfigOverride::query()->updateOrCreate(
            ['agent_id' => $agent->id],
            ['overrides' => $overrides],
        );

        return response()->json(['data' => $configuration->effectiveFor($agent)]);
    }

    public function agentConfig(string $agentId, AgentConfiguration $configuration): JsonResponse
    {
        $agent = Agent::query()->where('agent_id', $agentId)->firstOrFail();
        return response()->json(['data' => $configuration->effectiveFor($agent)]);
    }

    public function resetAgentConfig(string $agentId): JsonResponse
    {
        $agent = Agent::query()->where('agent_id', $agentId)->firstOrFail();
        AgentConfigOverride::query()->where('agent_id', $agent->id)->delete();

        return response()->json(['message' => 'Machine settings now inherit global defaults.']);
    }

    private function validatedConfig(Request $request): array
    {
        return Validator::make($request->all(), [
            'agent_name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'interval_seconds' => ['required', 'integer', 'min:5', 'max:3600'],
            'slow_interval_seconds' => ['required', 'integer', 'min:60', 'max:86400'],
            'send_processes' => ['required', 'boolean'],
            'exclude_processes' => ['present', 'array'],
            'exclude_processes.*' => ['string', 'max:255'],
        ])->validate();
    }
}
