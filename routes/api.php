<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CareController;
use App\Http\Controllers\Api\V1\HarvestController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\TreeController;
use Illuminate\Support\Facades\Route;

Route::post('register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1')
    ->name('register');
Route::post('login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('login');

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('user', [AuthController::class, 'me'])->name('user');

    Route::apiResource('trees', TreeController::class)
        ->only(['index', 'store', 'show']);

    Route::post('trees/{tree}/care', [CareController::class, 'store'])
        ->name('trees.care');

    Route::post('trees/{tree}/harvest', [HarvestController::class, 'store'])
        ->name('trees.harvest');

    Route::get('shop/items', [ShopController::class, 'index'])
        ->name('shop.index');

    Route::post('shop/purchases', [ShopController::class, 'store'])
        ->name('shop.purchase');

    Route::get('inventory', [InventoryController::class, 'index'])
        ->name('inventory.index');

    Route::post('inventory/{item}/use', [InventoryController::class, 'useItem'])
        ->whereNumber('item')
        ->name('inventory.use');
});
