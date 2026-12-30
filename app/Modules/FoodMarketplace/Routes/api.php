<?php

declare(strict_types=1);

use App\Modules\FoodMarketplace\Http\Controllers\FoodAdminController;
use App\Modules\FoodMarketplace\Http\Controllers\FoodCatalogueController;
use App\Modules\FoodMarketplace\Http\Controllers\FoodOrderController;
use App\Modules\FoodMarketplace\Http\Controllers\VendorController;
use Illuminate\Support\Facades\Route;

Route::prefix('food')->group(function (): void {
    Route::get('/categories', [FoodCatalogueController::class, 'categories']);
    Route::get('/vendors', [FoodCatalogueController::class, 'vendors']);
    Route::get('/vendors/{vendor}', [FoodCatalogueController::class, 'vendor']);
    Route::get('/items', [FoodCatalogueController::class, 'items']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/orders', [FoodOrderController::class, 'store']);
        Route::get('/my-orders', [FoodOrderController::class, 'myOrders']);
        Route::get('/orders/{foodOrder}', [FoodOrderController::class, 'show']);
        Route::patch('/orders/{foodOrder}/cancel', [FoodOrderController::class, 'cancel']);
        Route::post('/vendors/submit', [FoodAdminController::class, 'submitVendor']);

        Route::get('/vendor/profile', [VendorController::class, 'profile']);
        Route::patch('/vendor/toggle-open', [VendorController::class, 'toggleOpen']);
        Route::get('/vendor/items', [VendorController::class, 'items']);
        Route::post('/vendor/items', [VendorController::class, 'storeItem']);
        Route::patch('/vendor/items/{foodItem}', [VendorController::class, 'updateItem']);
        Route::delete('/vendor/items/{foodItem}', [VendorController::class, 'deleteItem']);
        Route::get('/vendor/orders', [VendorController::class, 'orders']);
        Route::patch('/vendor/orders/{foodOrder}/status', [VendorController::class, 'updateOrderStatus']);

        Route::get('/admin/vendors', [FoodAdminController::class, 'vendors']);
        Route::post('/admin/vendors', [FoodAdminController::class, 'registerVendor']);
        Route::patch('/admin/vendors/{vendor}/verify', [FoodAdminController::class, 'verifyVendor']);
        Route::patch('/admin/vendors/{vendor}/reject', [FoodAdminController::class, 'rejectVendor']);
        Route::get('/admin/orders', [FoodAdminController::class, 'orders']);
    });
});
