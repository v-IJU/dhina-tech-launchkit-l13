<?php

use App\Modules\Inventory\Controllers\Admin\StockController;
use Illuminate\Support\Facades\Route;

// Loaded inside the admin group: /{admin_path}/inventory/..., names "admin.inventory.*"
Route::get('inventory', [StockController::class, 'index'])->name('inventory.index');
Route::get('inventory/movements', [StockController::class, 'movements'])->name('inventory.movements');
Route::get('inventory/adjust', [StockController::class, 'adjustForm'])->name('inventory.adjust');
Route::post('inventory/adjust', [StockController::class, 'adjust'])->name('inventory.adjust.store');
