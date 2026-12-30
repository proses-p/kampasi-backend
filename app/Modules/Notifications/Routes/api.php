<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\AdminAuditLogController;
use App\Modules\Notifications\Http\Controllers\AdminDashboardController;
use App\Modules\Notifications\Http\Controllers\PlatformNotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/notifications', [PlatformNotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [PlatformNotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{notification}/read', [PlatformNotificationController::class, 'markRead']);
    Route::get('/admin/dashboard/summary', [AdminDashboardController::class, 'summary']);
    Route::get('/admin/audit-logs', [AdminAuditLogController::class, 'index']);
});
