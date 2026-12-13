<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Alert;
use App\Models\MetricSample;

class AlertEvaluator
{
    public function evaluateReport(Agent $agent, MetricSample $sample, array $report): void
    {
        $this->evaluateCpu($agent, $sample);
        $this->evaluateMemory($agent, $sample);
        $this->evaluateDrives($agent, $report['metrics']['drives'] ?? null);
        $this->evaluateHealth($agent, $report['health'] ?? null);
        $this->evaluateUptime($agent, data_get($report, 'system.boot_time'));
        $this->resolve($agent, 'agent_offline', '');
    }

    public function evaluateOffline(Agent $agent): void
    {
        $this->open(
            $agent,
            'agent_offline',
            '',
            'warning',
            'Device is offline',
            'No report received within three configured reporting intervals.',
            ['last_reported_at' => $agent->last_reported_at?->toIso8601String()],
        );
    }

    public function acknowledge(Alert $alert, int $userId): void
    {
        if ($alert->status === 'resolved') {
            return;
        }

        $alert->update([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
            'acknowledged_by' => $userId,
        ]);
    }

    public function resolveManually(Alert $alert): void
    {
        if ($alert->status !== 'resolved') {
            $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
        }
    }

    private function evaluateCpu(Agent $agent, MetricSample $sample): void
    {
        $latest = $agent->metricSamples()->whereNotNull('cpu_percent')->latest('sampled_at')->limit(2)->get();
        $triggered = $latest->count() === 2
            && $latest[0]->cpu_percent > 90
            && $latest[1]->cpu_percent > 90
            && $latest[1]->sampled_at->diffInSeconds($latest[0]->sampled_at) >= 300;

        if ($triggered) {
            $this->open($agent, 'cpu_high', '', 'warning', 'High CPU usage', 'CPU usage stayed above 90% for at least five minutes.', ['cpu_percent' => $sample->cpu_percent]);
        } else {
            $this->resolve($agent, 'cpu_high', '');
        }
    }

    private function evaluateMemory(Agent $agent, MetricSample $sample): void
    {
        if ($sample->ram_percent !== null && $sample->ram_percent > 90) {
            $this->open($agent, 'ram_high', '', 'warning', 'High memory usage', 'Memory usage is above 90%.', ['ram_percent' => $sample->ram_percent]);
        } else {
            $this->resolve($agent, 'ram_high', '');
        }
    }

    private function evaluateDrives(Agent $agent, ?array $drives): void
    {
        if ($drives === null) {
            return;
        }

        $activeKeys = [];
        foreach ($drives as $drive) {
            $total = (float) ($drive['total'] ?? 0);
            $free = (float) ($drive['free'] ?? 0);
            $mount = (string) ($drive['mount'] ?? 'unknown');
            if ($total <= 0) {
                continue;
            }

            $key = $mount;
            $activeKeys[] = $key;
            $freePercent = 100 * $free / $total;
            if ($freePercent < 10) {
                $this->open($agent, 'disk_space_low', $key, $freePercent < 5 ? 'critical' : 'warning', 'Low disk space', "{$mount} has less than 10% free space.", ['free_percent' => round($freePercent, 2), 'mount' => $mount]);
            } else {
                $this->resolve($agent, 'disk_space_low', $key);
            }
        }

        foreach ($agent->alerts()->where('type', 'disk_space_low')->where('status', '!=', 'resolved')->get() as $alert) {
            if (! in_array($alert->resource_key, $activeKeys, true)) {
                $this->resolveAlert($alert);
            }
        }
    }

    private function evaluateHealth(Agent $agent, ?array $health): void
    {
        if (! array_key_exists('disks', $health ?? [])) {
            return;
        }

        $unhealthy = [];
        foreach ($health['disks'] ?? [] as $disk) {
            $name = (string) ($disk['name'] ?? 'unknown');
            if (strcasecmp((string) ($disk['health'] ?? ''), 'Healthy') === 0) {
                continue;
            }

            $unhealthy[] = $name;
            $this->open($agent, 'disk_health', $name, 'critical', 'Disk health warning', "{$name} reports a non-healthy disk state.", $disk);
        }

        foreach ($agent->alerts()->where('type', 'disk_health')->where('status', '!=', 'resolved')->get() as $alert) {
            if (! in_array($alert->resource_key, $unhealthy, true)) {
                $this->resolveAlert($alert);
            }
        }
    }

    private function evaluateUptime(Agent $agent, mixed $bootTime): void
    {
        if ($bootTime !== null && now()->timestamp - (int) $bootTime > 7 * 86400) {
            $this->open($agent, 'uptime_long', '', 'info', 'Device has been running for over seven days', 'A restart may help apply updates and clear long-running resource buildup.', ['boot_time' => (int) $bootTime]);
        } else {
            $this->resolve($agent, 'uptime_long', '');
        }
    }

    private function open(Agent $agent, string $type, string $resource, string $severity, string $title, string $message, array $metadata = []): void
    {
        $fingerprint = hash('sha256', $type.'|'.$resource);
        $alert = $agent->alerts()->where('fingerprint_hash', $fingerprint)->where('status', '!=', 'resolved')->latest('id')->first();
        $values = [
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'metadata' => $metadata,
            'last_seen_at' => now(),
        ];

        if ($alert) {
            $alert->update($values);
            return;
        }

        $agent->alerts()->create($values + [
            'fingerprint_hash' => $fingerprint,
            'type' => $type,
            'resource_key' => $resource,
            'status' => 'open',
            'opened_at' => now(),
        ]);
    }

    private function resolve(Agent $agent, string $type, string $resource): void
    {
        $fingerprint = hash('sha256', $type.'|'.$resource);
        foreach ($agent->alerts()->where('fingerprint_hash', $fingerprint)->where('status', '!=', 'resolved')->get() as $alert) {
            $this->resolveAlert($alert);
        }
    }

    private function resolveAlert(Alert $alert): void
    {
        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
    }
}
