<?php

use App\Modules\Pos\Controllers\Admin\SalesController;
use Illuminate\Support\Facades\Route;

// Loaded inside the admin group: /{admin_path}/pos/..., names "admin.pos.*"
Route::prefix('pos')->name('pos.')->controller(SalesController::class)->group(function () {
    Route::get('sales', 'index')->name('sales.index');
    Route::get('sales/{sale}', 'show')->name('sales.show');
    Route::get('returns', 'returns')->name('returns.index');
    Route::get('shifts', 'shifts')->name('shifts.index');
    Route::get('price-check', 'priceCheck')->name('price-check.index');
    Route::get('sync-errors', 'syncErrors')->name('sync-errors.index');
    Route::patch('sync-errors/{error}', 'resolve')->name('sync-errors.resolve');
});
