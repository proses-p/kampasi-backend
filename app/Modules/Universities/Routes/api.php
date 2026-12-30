<?php

declare(strict_types=1);

use App\Modules\Universities\Http\Controllers\UniversityController;
use Illuminate\Support\Facades\Route;

Route::get('/universities', [UniversityController::class, 'index']);
Route::get('/universities/{university}/programmes', [UniversityController::class, 'programmes']);
Route::get('/programmes/{programme}/courses', [UniversityController::class, 'courses']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/universities', [UniversityController::class, 'storeUniversity']);
    Route::post('/universities/{university}/programmes', [UniversityController::class, 'storeProgramme']);
    Route::post('/programmes/{programme}/courses', [UniversityController::class, 'storeCourse']);
    Route::get('/contributor/my-entries', [UniversityController::class, 'myEntries']);

    Route::prefix('admin')->group(function (): void {
        Route::get('/pending-approvals', [UniversityController::class, 'pendingApprovals']);
        Route::patch('/universities/{university}/approve', [UniversityController::class, 'approveUniversity']);
        Route::patch('/universities/{university}/reject', [UniversityController::class, 'rejectUniversity']);
        Route::patch('/programmes/{programme}/approve', [UniversityController::class, 'approveProgramme']);
        Route::patch('/programmes/{programme}/reject', [UniversityController::class, 'rejectProgramme']);
        Route::patch('/courses/{course}/approve', [UniversityController::class, 'approveCourse']);
        Route::patch('/courses/{course}/reject', [UniversityController::class, 'rejectCourse']);
    });
});
