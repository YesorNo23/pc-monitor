<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\MonitorController;
use App\Http\Controllers\Admin\AlertsController;
use App\Http\Controllers\Admin\PreferencesController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\AuthController;

Route::prefix('admin/api/auth')->name('admin.api.auth.')->middleware('throttle:10,1')->group(function (): void {
    Route::get('/csrf', [AuthController::class, 'csrf'])->name('csrf');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::middleware('auth')->group(function (): void {
        Route::get('/user', [AuthController::class, 'user'])->name('user');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
});

Route::prefix('admin/api')->name('admin.api.')->middleware(['auth', 'administrator'])->group(function (): void {
    Route::get('/overview', [MonitorController::class, 'overview'])->name('overview');
    Route::get('/agents', [MonitorController::class, 'agents'])->name('agents.index');
    Route::get('/agents/{agentId}', [MonitorController::class, 'show'])->name('agents.show');
    Route::get('/agents/{agentId}/config', [MonitorController::class, 'agentConfig'])->name('agents.config.show');
    Route::get('/config', [MonitorController::class, 'globalConfig'])->name('config.show');
    Route::put('/config', [MonitorController::class, 'updateGlobalConfig'])->name('config.update');
    Route::put('/agents/{agentId}/config', [MonitorController::class, 'updateAgentConfig'])->name('agents.config.update');
    Route::delete('/agents/{agentId}/config', [MonitorController::class, 'resetAgentConfig'])->name('agents.config.reset');
    Route::get('/alerts', [AlertsController::class, 'index'])->name('alerts.index');
    Route::post('/alerts/{alert}/acknowledge', [AlertsController::class, 'acknowledge'])->name('alerts.acknowledge');
    Route::post('/alerts/{alert}/resolve', [AlertsController::class, 'resolve'])->name('alerts.resolve');
    Route::get('/settings/web', [PreferencesController::class, 'show'])->name('settings.web.show');
    Route::put('/settings/web', [PreferencesController::class, 'update'])->name('settings.web.update');
    Route::get('/reports/metrics.csv', [ReportController::class, 'metrics'])->name('reports.metrics');
});
