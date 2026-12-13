<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\HealthEvent;
use App\Models\MetricSample;
use App\Models\ProcessSnapshot;
use App\Models\ProcessTopSample;
use App\Services\AgentConfiguration;
use App\Services\AlertEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AgentReportController extends Controller
{
    public function store(Request $request, AgentConfiguration $configuration, AlertEvaluator $alerts): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'agent_id' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/i'],
            'config_version' => ['required', 'integer', 'min:0'],
            'settings' => ['required', 'array'],
            'agent_name' => ['nullable', 'string', 'max:255'],
            'agent_version' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:255'],
            'hostname' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'in:windows,linux,darwin'],
            'arch' => ['nullable', 'string', 'max:30'],
            'cpu_cores' => ['required', 'integer', 'min:1', 'max:65535'],
            'logged_user' => ['nullable', 'string', 'max:255'],
            'ip' => ['nullable', 'ip'],
            'mac' => ['nullable', 'string', 'max:32'],
            'interfaces' => ['nullable', 'array'],
            'interfaces.*.name' => ['nullable', 'string', 'max:255'],
            'interfaces.*.mac' => ['nullable', 'string', 'max:32'],
            'interfaces.*.ips' => ['nullable', 'array'],
            'interfaces.*.ips.*' => ['ip'],
            'system' => ['required', 'array'],
            'system.os_version' => ['nullable', 'string', 'max:255'],
            'system.cpu' => ['nullable', 'string', 'max:255'],
            'system.ram_mb' => ['nullable', 'integer', 'min:0'],
            'system.model' => ['nullable', 'string', 'max:255'],
            'system.serial' => ['nullable', 'string', 'max:255'],
            'system.boot_time' => ['nullable', 'integer', 'min:0'],
            'interval_seconds' => ['required', 'integer', 'min:5', 'max:3600'],
            'time' => ['required', 'date'],
            'processes' => ['nullable', 'array', 'max:10000'],
            'processes.*.pid' => ['required', 'integer', 'min:0'],
            'processes.*.name' => ['required', 'string', 'max:255'],
            'processes.*.user' => ['nullable', 'string', 'max:255'],
            'processes.*.memory_bytes' => ['nullable', 'numeric', 'min:0'],
            'processes.*.cpu_seconds' => ['nullable', 'numeric', 'min:0'],
            'metrics' => ['required', 'array'],
            'metrics.cpu' => ['nullable', 'array'],
            'metrics.cpu.*' => ['nullable', 'numeric', 'min:0'],
            'metrics.memory' => ['nullable', 'array'],
            'metrics.memory.*' => ['nullable', 'numeric', 'min:0'],
            'metrics.drives' => ['nullable', 'array'],
            'metrics.drives.*.mount' => ['nullable', 'string', 'max:255'],
            'metrics.drives.*.total' => ['nullable', 'numeric', 'min:0'],
            'metrics.drives.*.free' => ['nullable', 'numeric', 'min:0'],
            'metrics.disk_io' => ['nullable', 'array'],
            'metrics.disk_io.*' => ['array'],
            'health' => ['nullable', 'array'],
            'health.disks' => ['nullable', 'array'],
            'health.events' => ['nullable', 'array'],
            'health.events.*.log' => ['nullable', 'string', 'max:40'],
            'health.events.*.provider' => ['nullable', 'string', 'max:255'],
            'health.events.*.id' => ['nullable', 'integer', 'min:0'],
            'health.events.*.time' => ['nullable', 'date'],
            'health.events.*.message' => ['nullable', 'string', 'max:20000'],
            'health.pending_reboot' => ['nullable', 'boolean'],
        ])->validate();

        $response = DB::transaction(function () use ($data, $configuration, $alerts): array {
            $receivedAt = CarbonImmutable::now();
            $agent = Agent::query()->firstOrNew(['agent_id' => $data['agent_id']]);
            $previousMetrics = $agent->exists
                ? $agent->metricSamples()->latest('sampled_at')->first()
                : null;
            $snapshot = $agent->exists ? $agent->processSnapshot()->first() : null;
            $previousProcesses = $snapshot?->processes ?? [];
            $previousAt = $snapshot?->sampled_at;
            $previousBoot = data_get($agent->system_info, 'boot_time');
            $currentBoot = data_get($data, 'system.boot_time');
            $bootChanged = $previousBoot !== null && $currentBoot !== null
                && abs((int) $currentBoot - (int) $previousBoot) > 60;

            if ($bootChanged) {
                $previousMetrics = null;
                $previousProcesses = [];
                $previousAt = null;
            }

            $agent->fill([
                'agent_name' => $data['agent_name'] ?? '',
                'agent_version' => $data['agent_version'] ?? null,
                'location' => $data['location'] ?? '',
                'hostname' => $data['hostname'],
                'platform' => $data['platform'],
                'arch' => $data['arch'] ?? '',
                'cpu_cores' => $data['cpu_cores'],
                'logged_user' => $data['logged_user'] ?? null,
                'ip' => $data['ip'] ?? null,
                'mac' => $data['mac'] ?? null,
                'interfaces' => $data['interfaces'] ?? [],
                'system_info' => $data['system'],
                'interval_seconds' => $data['interval_seconds'],
                'reported_config_version' => $data['config_version'],
                'last_reported_at' => $receivedAt,
            ])->save();

            $metrics = $data['metrics'];
            $processes = $data['processes'] ?? [];
            $elapsed = $previousAt ? max(0, $previousAt->diffInSeconds($receivedAt, false)) : 0;
            $cpuIdle = data_get($metrics, 'cpu.idle');
            $cpuTotal = data_get($metrics, 'cpu.total');
            $cpuPercent = $this->cpuPercent($cpuIdle, $cpuTotal, $previousMetrics);
            $topProcesses = $this->topProcesses($processes, $previousProcesses, $elapsed, $data['cpu_cores']);

            if ($data['platform'] === 'darwin' && $elapsed > 0 && $cpuPercent === null) {
                $used = $this->processCpuDelta($processes, $previousProcesses);
                $cpuPercent = min(100, max(0, 100 * $used / ($elapsed * $data['cpu_cores'])));
            }

            [$memoryTotal, $memoryAvailable] = $this->memoryValues($metrics['memory'] ?? [], $data['platform']);
            $ramPercent = $memoryTotal > 0
                ? min(100, max(0, 100 * (1 - $memoryAvailable / $memoryTotal)))
                : null;

            $sample = MetricSample::query()->create([
                'agent_id' => $agent->id,
                'sampled_at' => $receivedAt,
                'cpu_idle' => $cpuIdle,
                'cpu_total' => $cpuTotal,
                'cpu_percent' => $cpuPercent,
                'memory_total' => $memoryTotal,
                'memory_available' => $memoryAvailable,
                'ram_percent' => $ramPercent,
                'drives' => $metrics['drives'] ?? [],
                'disk_io' => $metrics['disk_io'] ?? [],
                'raw_metrics' => $metrics,
            ]);

            $snapshot = $snapshot ?? new ProcessSnapshot(['agent_id' => $agent->id]);
            $snapshot->fill(['sampled_at' => $receivedAt, 'processes' => $processes])->save();

            ProcessTopSample::query()->create([
                'agent_id' => $agent->id,
                'sampled_at' => $receivedAt,
                'top_processes' => $topProcesses,
            ]);

            $this->storeHealth($agent, $data['health'] ?? []);

            $effectiveConfig = $configuration->effectiveFor($agent);
            $configuration->syncVersion($agent, $effectiveConfig);
            if ($data['config_version'] === $agent->config_version) {
                $agent->config_synced_at = $receivedAt;
                $agent->save();
            }

            $alerts->evaluateReport($agent, $sample, $data);

            return $data['config_version'] !== $agent->config_version
                ? ['config_version' => $agent->config_version, 'config' => $effectiveConfig]
                : [];
        });

        return response()->json((object) $response);
    }

    private function cpuPercent(mixed $idle, mixed $total, ?MetricSample $previous): ?float
    {
        if ($idle === null || $total === null || $previous?->cpu_idle === null || $previous->cpu_total === null) {
            return null;
        }

        $deltaIdle = (float) $idle - (float) $previous->cpu_idle;
        $deltaTotal = (float) $total - (float) $previous->cpu_total;

        if ($deltaIdle < 0 || $deltaTotal <= 0 || $deltaIdle > $deltaTotal) {
            return null;
        }

        return min(100, max(0, 100 * (1 - $deltaIdle / $deltaTotal)));
    }

    private function memoryValues(array $memory, string $platform): array
    {
        $total = (float) ($memory['total'] ?? 0);
        $available = (float) ($memory['available'] ?? 0);

        if ($platform === 'darwin') {
            $available = ((float) ($memory['pages_free'] ?? 0) + (float) ($memory['pages_inactive'] ?? 0))
                * (float) ($memory['page_size'] ?? 0);
        }

        return [$total, min($total, max(0, $available))];
    }

    private function topProcesses(array $current, array $previous, int $elapsed, int $cores): array
    {
        if ($elapsed <= 0 || $cores <= 0) {
            return [];
        }

        $old = [];
        foreach ($previous as $process) {
            $old[(string) ($process['pid'] ?? '').'|'.(string) ($process['name'] ?? '')] = $process;
        }

        $ranked = [];
        foreach ($current as $process) {
            $key = (string) ($process['pid'] ?? '').'|'.(string) ($process['name'] ?? '');
            $before = $old[$key] ?? null;
            if ($before === null) {
                continue;
            }

            $delta = (float) ($process['cpu_seconds'] ?? 0) - (float) ($before['cpu_seconds'] ?? 0);
            if ($delta < 0) {
                continue;
            }

            $ranked[] = [
                'pid' => (int) ($process['pid'] ?? 0),
                'name' => (string) ($process['name'] ?? ''),
                'cpu_percent' => 100 * $delta / ($elapsed * $cores),
                'delta_cpu_seconds' => $delta,
            ];
        }

        usort($ranked, fn (array $a, array $b): int => $b['cpu_percent'] <=> $a['cpu_percent']);

        return array_slice($ranked, 0, 5);
    }

    private function processCpuDelta(array $current, array $previous): float
    {
        $old = [];
        foreach ($previous as $process) {
            $old[(string) ($process['pid'] ?? '').'|'.(string) ($process['name'] ?? '')] = $process;
        }

        $total = 0.0;
        foreach ($current as $process) {
            $key = (string) ($process['pid'] ?? '').'|'.(string) ($process['name'] ?? '');
            $before = $old[$key] ?? null;
            if ($before === null) {
                continue;
            }

            $delta = (float) ($process['cpu_seconds'] ?? 0) - (float) ($before['cpu_seconds'] ?? 0);
            if ($delta >= 0) {
                $total += $delta;
            }
        }

        return $total;
    }

    private function storeHealth(Agent $agent, array $health): void
    {
        if (array_key_exists('disks', $health)) {
            $agent->health_disks = $health['disks'] ?? [];
        }
        if (array_key_exists('pending_reboot', $health)) {
            $agent->pending_reboot = (bool) $health['pending_reboot'];
        }
        $agent->save();

        foreach ($health['events'] ?? [] as $event) {
            if (! is_array($event)) {
                continue;
            }

            $occurredAt = isset($event['time']) ? CarbonImmutable::parse($event['time']) : null;
            $dedupe = implode('|', [
                $agent->agent_id,
                (string) ($event['log'] ?? ''),
                (string) ($event['provider'] ?? ''),
                (string) ($event['id'] ?? 0),
                $occurredAt?->toIso8601String() ?? '',
                (string) ($event['message'] ?? ''),
            ]);

            HealthEvent::query()->insertOrIgnore([
                'agent_id' => $agent->id,
                'event_hash' => hash('sha256', $dedupe),
                'log' => $event['log'] ?? '',
                'provider' => $event['provider'] ?? '',
                'event_id' => $event['id'] ?? 0,
                'occurred_at' => $occurredAt,
                'received_at' => now(),
                'message' => $event['message'] ?? null,
            ]);
        }
    }
}
