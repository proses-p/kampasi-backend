<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AcademicAssistance\Http\Requests\CreateQuotationRequest;
use App\Modules\AcademicAssistance\Http\Requests\UploadDeliverableRequest;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicAssistance\Services\AcademicAssistanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ExpertController extends Controller
{
    public function assignments(Request $request): JsonResponse
    {
        $expert = $request->user()->expertProfile()->first();
        abort_unless($expert !== null && $expert->is_verified, 403);

        $requests = $expert->assignedRequests()
            ->with(['service', 'university', 'student', 'latestQuotation'])
            ->latest()
            ->paginate(15);

        return response()->json($requests);
    }

    public function createQuotation(
        CreateQuotationRequest $request,
        ServiceRequest $serviceRequest,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        $quotation = $academicAssistanceService->createQuotation(
            $serviceRequest,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Quotation submitted.',
            'data' => $quotation,
        ], 201);
    }

    public function start(
        Request $request,
        ServiceRequest $serviceRequest,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        Gate::authorize('start', $serviceRequest);
        $started = $academicAssistanceService->startRequest($serviceRequest, $request->user());

        return response()->json([
            'message' => 'Work started.',
            'data' => $started,
        ]);
    }

    public function uploadDeliverable(
        UploadDeliverableRequest $request,
        ServiceRequest $serviceRequest,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        $deliverable = $academicAssistanceService->uploadDeliverable(
            $serviceRequest,
            $request->user(),
            $request->file('file'),
            $request->input('notes'),
        );

        return response()->json([
            'message' => 'Deliverable uploaded.',
            'data' => $deliverable,
        ], 201);
    }
}
