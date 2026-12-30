<?php

declare(strict_types=1);

use App\Modules\AcademicLibrary\Http\Controllers\AcademicMaterialController;
use App\Modules\AcademicLibrary\Http\Controllers\MaterialModerationController;
use Illuminate\Support\Facades\Route;

Route::prefix('library')->group(function (): void {
    Route::get('/categories', [AcademicMaterialController::class, 'categories']);
    Route::get('/materials', [AcademicMaterialController::class, 'index']);
    Route::get('/materials/{material}', [AcademicMaterialController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/materials/{material}/download', [AcademicMaterialController::class, 'download']);
        Route::post('/materials/{material}/favorite', [AcademicMaterialController::class, 'favorite']);
        Route::get('/favorites', [AcademicMaterialController::class, 'favorites']);
        Route::post('/materials', [AcademicMaterialController::class, 'store']);
        Route::get('/my-submissions', [AcademicMaterialController::class, 'mySubmissions']);

        Route::get('/admin/pending', [MaterialModerationController::class, 'pending']);
        Route::patch('/admin/materials/{material}/approve', [MaterialModerationController::class, 'approve']);
        Route::patch('/admin/materials/{material}/reject', [MaterialModerationController::class, 'reject']);
    });
});
