<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetricSample;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function metrics(Request $request): StreamedResponse
    {
        $maxDays = (int) config('pc-monitor.retention_days', 15);
        $to = $request->date('to')?->endOfDay() ?? now();
        $from = $request->date('from')?->startOfDay() ?? $to->copy()->subDay();
        abort_if($from->greaterThan($to), 422, 'Start date must be before end date.');
        $floor = now()->subDays($maxDays);
        if ($from->lessThan($floor)) $from = $floor;

        return response()->streamDownload(function () use ($request, $from, $to): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['sampled_at', 'agent_name', 'hostname', 'platform', 'cpu_percent', 'ram_percent', 'memory_used_bytes', 'memory_total_bytes', 'drives']);
            MetricSample::query()->with('agent:id,agent_name,hostname,platform')
                ->whereBetween('sampled_at', [$from, $to])->when($request->filled('agent_id'), fn ($q) => $q->where('agent_id', $request->integer('agent_id')))
                ->orderBy('sampled_at')->chunk(1000, function ($samples) use ($out): void {
                    foreach ($samples as $sample) fputcsv($out, [$sample->sampled_at?->toIso8601String(), $sample->agent?->agent_name, $sample->agent?->hostname, $sample->agent?->platform, $sample->cpu_percent, $sample->ram_percent, max(0, (int) $sample->memory_total - (int) $sample->memory_available), $sample->memory_total, json_encode($sample->drives)]);
                });
            fclose($out);
        }, 'pc-monitor-metrics.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
