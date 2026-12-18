<?php

use App\Modules\Pos\Controllers\Api\TillSyncController;
use Illuminate\Support\Facades\Route;

// Loaded by PosServiceProvider: /api/pos/v1/..., names "api.pos.*". Till (register) tokens only.
Route::post('activate', [TillSyncController::class, 'activate'])->middleware('throttle:10,1')->name('activate');

Route::middleware(['auth:sanctum', 'pos.till', 'throttle:600,1'])->group(function () {
    Route::get('bootstrap', [TillSyncController::class, 'bootstrap'])->name('bootstrap');
    Route::get('pull', [TillSyncController::class, 'pull'])->name('pull');
    Route::post('push', [TillSyncController::class, 'push'])->name('push');
});
