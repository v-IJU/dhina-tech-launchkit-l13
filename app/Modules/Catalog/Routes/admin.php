<?php

use App\Modules\Catalog\Controllers\Admin\CategoryController;
use App\Modules\Catalog\Controllers\Admin\ProductController;
use App\Modules\Catalog\Controllers\Admin\TaxRateController;
use Illuminate\Support\Facades\Route;

// Loaded inside the admin group: /{admin_path}/catalog/..., names "admin.catalog.*"
Route::prefix('catalog')->name('catalog.')->group(function () {
    Route::resource('products', ProductController::class)->except('show');
    Route::resource('categories', CategoryController::class)->except('show');
    Route::resource('tax-rates', TaxRateController::class)->except('show')->parameters(['tax-rates' => 'taxRate']);
});
