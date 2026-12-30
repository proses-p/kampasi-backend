<?php

declare(strict_types=1);

use App\Modules\AcademicAssistance\Http\Controllers\AssistanceAdminController;
use App\Modules\AcademicAssistance\Http\Controllers\ExpertController;
use App\Modules\AcademicAssistance\Http\Controllers\ServiceRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('assistance')->group(function (): void {
    Route::get('/services', [ServiceRequestController::class, 'services']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/requests', [ServiceRequestController::class, 'store']);
        Route::get('/my-requests', [ServiceRequestController::class, 'myRequests']);
        Route::get('/requests/{serviceRequest}', [ServiceRequestController::class, 'show']);
        Route::patch('/quotations/{quotation}/respond', [ServiceRequestController::class, 'respondToQuotation']);
        Route::post('/requests/{serviceRequest}/revisions', [ServiceRequestController::class, 'requestRevision']);
        Route::patch('/requests/{serviceRequest}/complete', [ServiceRequestController::class, 'complete']);
        Route::get('/attachments/{attachment}/download', [ServiceRequestController::class, 'downloadAttachment']);
        Route::get('/deliverables/{deliverable}/download', [ServiceRequestController::class, 'downloadDeliverable']);

        Route::get('/expert/assignments', [ExpertController::class, 'assignments']);
        Route::post('/expert/requests/{serviceRequest}/quotations', [ExpertController::class, 'createQuotation']);
        Route::patch('/expert/requests/{serviceRequest}/start', [ExpertController::class, 'start']);
        Route::post('/expert/requests/{serviceRequest}/deliverables', [ExpertController::class, 'uploadDeliverable']);

        Route::get('/admin/requests', [AssistanceAdminController::class, 'requests']);
        Route::get('/admin/experts', [AssistanceAdminController::class, 'experts']);
        Route::post('/admin/experts', [AssistanceAdminController::class, 'registerExpert']);
        Route::patch('/admin/requests/{serviceRequest}/assign', [AssistanceAdminController::class, 'assignExpert']);
    });
});
