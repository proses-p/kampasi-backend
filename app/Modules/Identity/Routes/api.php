<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\AdminUserController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->controller(AuthController::class)->group(function (): void {
    Route::post('/register', 'register');
    Route::post('/login', 'login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', 'me');
        Route::post('/ping', 'ping');
        Route::post('/logout', 'logout');
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::patch('/password', [ProfileController::class, 'updatePassword']);
        Route::get('/sessions', [ProfileController::class, 'sessions']);
        Route::post('/sessions/logout-others', [ProfileController::class, 'logoutOtherSessions']);
    });
});

Route::middleware('auth:sanctum')->prefix('admin')->controller(AdminUserController::class)->group(function (): void {
    Route::get('/users', 'index');
    Route::patch('/users/{user}/roles', 'updateRoles');
});
