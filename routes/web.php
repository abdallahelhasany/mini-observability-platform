<?php

use App\Http\Controllers\AlertRuleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\EndpointController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', [ProjectController::class, 'home'])->name('home');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::post('/projects/{project}/token', [ProjectController::class, 'rotate'])->name('projects.rotate');

    Route::prefix('/p/{project}')->scopeBindings()->group(function () {
        Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
        Route::get('/endpoint', [EndpointController::class, 'show'])->name('endpoint');

        Route::get('/issues', [IssueController::class, 'index'])->name('issues.index');
        Route::get('/issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
        Route::patch('/issues/{issue}/status', [IssueController::class, 'update'])->name('issues.status');

        Route::get('/alerts', [AlertRuleController::class, 'index'])->name('alerts.index');
        Route::post('/alerts', [AlertRuleController::class, 'store'])->name('alerts.store');
        Route::patch('/alerts/{alertRule}/toggle', [AlertRuleController::class, 'toggle'])->name('alerts.toggle');
        Route::delete('/alerts/{alertRule}', [AlertRuleController::class, 'destroy'])->name('alerts.destroy');

        Route::get('/demo', [DemoController::class, 'show'])->name('demo');
        Route::get('/demo/work', [DemoController::class, 'work'])->name('demo.work');
        Route::post('/demo/fail', [DemoController::class, 'fail'])->name('demo.fail');
    });
});
