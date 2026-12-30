<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\PaymentAdminController;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Http\Controllers\PlatformSettingsController;
use Illuminate\Support\Facades\Route;

Route::post('/payments/webhook/mobile-money', [PaymentController::class, 'webhook']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/payments/initiate', [PaymentController::class, 'initiate']);
    Route::get('/payments/my-payments', [PaymentController::class, 'myPayments']);
    Route::get('/payments/{payment}', [PaymentController::class, 'show']);
    Route::post('/payments/sandbox/simulate-success/{payment}', [PaymentController::class, 'simulateSuccess']);

    Route::get('/payments/admin/all', [PaymentAdminController::class, 'all']);
    Route::patch('/payments/admin/{payment}/confirm-cash', [PaymentAdminController::class, 'confirmCash']);
    Route::get('/payments/admin/commissions', [PaymentAdminController::class, 'commissions']);
    Route::get('/admin/settings', [PlatformSettingsController::class, 'show']);
    Route::patch('/admin/settings', [PlatformSettingsController::class, 'update']);
    Route::post('/admin/settings/toggle-free-mode', [PlatformSettingsController::class, 'toggleFreeMode']);
});
