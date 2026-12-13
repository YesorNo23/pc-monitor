<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Alert::query()->with('agent:id,agent_id,agent_name,hostname,location');
        if ($request->filled('status') && $request->string('status') !== 'all') $query->where('status', $request->string('status'));
        if ($request->filled('severity')) $query->where('severity', $request->string('severity'));
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->trim().'%';
            $query->where(fn ($q) => $q->where('title', 'ilike', $term)->orWhere('message', 'ilike', $term));
        }
        return response()->json($query->latest('last_seen_at')->paginate(min((int) $request->input('per_page', 25), 100)));
    }

    public function acknowledge(Request $request, Alert $alert): JsonResponse
    {
        abort_unless($alert->status === 'open', 409, 'Only open alerts can be acknowledged.');
        $alert->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'acknowledged_by' => $request->user()->id]);
        return response()->json(['data' => $alert->fresh()]);
    }

    public function resolve(Alert $alert): JsonResponse
    {
        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
        return response()->json(['data' => $alert->fresh()]);
    }
}
