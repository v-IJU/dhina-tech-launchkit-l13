<?php

use App\Modules\Stores\Controllers\Admin\StoreController;
use Illuminate\Support\Facades\Route;

// Loaded inside the admin group: /{admin_path}/stores, names "admin.stores.*"
Route::post('stores/{store}/registers', [StoreController::class, 'addRegister'])->name('stores.registers.store');
Route::post('stores/registers/{register}/code', [StoreController::class, 'activationCode'])->name('stores.registers.code');
Route::patch('stores/registers/{register}/toggle', [StoreController::class, 'toggleRegister'])->name('stores.registers.toggle');
Route::post('stores/{store}/staff', [StoreController::class, 'saveStaff'])->name('stores.staff');
Route::post('stores/{store}/staff/{user}/pin', [StoreController::class, 'setPin'])->name('stores.staff.pin');
Route::resource('stores', StoreController::class)->except('show')->parameters(['stores' => 'store']);
