<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\System\HealthCheckController;
use Illuminate\Support\Facades\Route;

Route::get('health', [HealthCheckController::class, 'live'])
    ->name('health.live');

Route::get('health/ready', [HealthCheckController::class, 'ready'])
    ->middleware('throttle:30,1')
    ->name('health.ready');

Route::get('/', HomeController::class);

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed', 'branch.access', 'permission:dashboard.view'])
    ->get('/dashboard', DashboardController::class)
    ->name('dashboard');

require __DIR__.'/auth.php';
require __DIR__.'/access.php';
require __DIR__.'/master.php';
require __DIR__.'/system.php';
