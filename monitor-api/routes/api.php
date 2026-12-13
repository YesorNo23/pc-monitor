<?php

use App\Http\Controllers\Api\AgentReportController;
use App\Http\Middleware\EnsureAgentApiKey;
use Illuminate\Support\Facades\Route;

Route::post('/agent/report', [AgentReportController::class, 'store'])
    ->middleware(EnsureAgentApiKey::class)
    ->name('agent.report');
