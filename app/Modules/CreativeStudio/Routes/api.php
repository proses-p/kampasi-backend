<?php

declare(strict_types=1);

use App\Modules\CreativeStudio\Http\Controllers\DesignerController;
use App\Modules\CreativeStudio\Http\Controllers\DesignRequestController;
use App\Modules\CreativeStudio\Http\Controllers\StudioAdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('studio')->group(function (): void {
    Route::get('/services', [DesignRequestController::class, 'services']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/requests', [DesignRequestController::class, 'store']);
        Route::get('/my-requests', [DesignRequestController::class, 'myRequests']);
        Route::get('/requests/{designRequest}', [DesignRequestController::class, 'show']);
        Route::patch('/quotations/{quotation}/respond', [DesignRequestController::class, 'respondToQuotation']);
        Route::post('/requests/{designRequest}/revisions', [DesignRequestController::class, 'requestRevision']);
        Route::patch('/requests/{designRequest}/complete', [DesignRequestController::class, 'complete']);
        Route::get('/attachments/{attachment}/download', [DesignRequestController::class, 'downloadAttachment']);
        Route::get('/deliverables/{deliverable}/download', [DesignRequestController::class, 'downloadDeliverable']);

        Route::get('/designer/assignments', [DesignerController::class, 'assignments']);
        Route::post('/designer/requests/{designRequest}/quotations', [DesignerController::class, 'createQuotation']);
        Route::patch('/designer/requests/{designRequest}/start', [DesignerController::class, 'start']);
        Route::post('/designer/requests/{designRequest}/deliverables', [DesignerController::class, 'uploadDeliverable']);

        Route::get('/admin/requests', [StudioAdminController::class, 'requests']);
        Route::get('/admin/designers', [StudioAdminController::class, 'designers']);
        Route::post('/admin/designers', [StudioAdminController::class, 'registerDesigner']);
        Route::patch('/admin/requests/{designRequest}/assign', [StudioAdminController::class, 'assignDesigner']);
    });
});
