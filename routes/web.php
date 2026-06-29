<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed', 'permission:dashboard.view'])
    ->get('/dashboard', DashboardController::class)
    ->name('dashboard');

require __DIR__.'/auth.php';
require __DIR__.'/access.php';
require __DIR__.'/master.php';
require __DIR__.'/system.php';
