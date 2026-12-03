<?php

use App\Http\Controllers\Api\IngestController;
use App\Http\Middleware\AuthenticateIngestToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([AuthenticateIngestToken::class, 'throttle:ingest'])->group(function () {
    Route::post('/errors', [IngestController::class, 'error'])->name('api.errors');
    Route::post('/metrics', [IngestController::class, 'metrics'])->name('api.metrics');
});
