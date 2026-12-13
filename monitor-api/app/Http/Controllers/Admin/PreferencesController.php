<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PreferencesController extends Controller
{
    private function defaults(): array
    {
        return ['refresh_seconds' => 30, 'timezone' => 'Asia/Bangkok', 'theme' => 'system'];
    }

    public function show(Request $request): JsonResponse
    {
        $preferences = UserPreference::query()->firstOrCreate(['user_id' => $request->user()->id], ['preferences' => $this->defaults()]);
        return response()->json(['data' => array_merge($this->defaults(), $preferences->preferences ?? [])]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'refresh_seconds' => ['required', 'integer', 'min:5', 'max:300'],
            'timezone' => ['required', 'timezone'],
            'theme' => ['required', 'in:light,dark,system'],
        ]);
        $preferences = UserPreference::query()->updateOrCreate(['user_id' => $request->user()->id], ['preferences' => $validated]);
        return response()->json(['data' => $preferences->preferences]);
    }
}
