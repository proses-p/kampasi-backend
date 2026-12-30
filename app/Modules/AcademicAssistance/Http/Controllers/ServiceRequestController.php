<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AcademicAssistance\Http\Requests\RequestRevisionRequest;
use App\Modules\AcademicAssistance\Http\Requests\RespondQuotationRequest;
use App\Modules\AcademicAssistance\Http\Requests\SubmitServiceRequest;
use App\Modules\AcademicAssistance\Models\AcademicService;
use App\Modules\AcademicAssistance\Models\Quotation;
use App\Modules\AcademicAssistance\Models\RequestAttachment;
use App\Modules\AcademicAssistance\Models\ServiceDeliverable;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicAssistance\Services\AcademicAssistanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceRequestController extends Controller
{
    public function services(): JsonResponse
    {
        return response()->json([
            'data' => AcademicService::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(
        SubmitServiceRequest $request,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        $serviceRequest = $academicAssistanceService->submitRequest(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Service request submitted.',
            'data' => $serviceRequest,
        ], 201);
    }

    public function myRequests(Request $request): JsonResponse
    {
        $requests = ServiceRequest::query()
            ->where('student_id', $request->user()->id)
            ->with(['service', 'assignedExpert.user', 'latestQuotation.expert'])
            ->latest()
            ->paginate(15);

        return response()->json($requests);
    }

    public function show(ServiceRequest $serviceRequest): JsonResponse
    {
        Gate::authorize('view', $serviceRequest);
        $serviceRequest->load([
            'student',
            'university',
            'service',
            'assignedExpert.user',
            'attachments.uploader',
            'quotations.expert.user',
            'deliverables.expert.user',
            'revisions.requester',
        ]);

        return response()->json(['data' => $serviceRequest]);
    }

    public function respondToQuotation(
        RespondQuotationRequest $request,
        Quotation $quotation,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        $updatedQuotation = $academicAssistanceService->respondToQuotation(
            $quotation,
            $request->user(),
            $request->string('status')->toString(),
        );

        return response()->json([
            'message' => 'Quotation response recorded.',
            'data' => $updatedQuotation,
        ]);
    }

    public function requestRevision(
        RequestRevisionRequest $request,
        ServiceRequest $serviceRequest,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        $revision = $academicAssistanceService->requestRevision(
            $serviceRequest,
            $request->user(),
            $request->string('feedback')->toString(),
        );

        return response()->json([
            'message' => 'Revision requested.',
            'data' => $revision,
        ], 201);
    }

    public function complete(
        Request $request,
        ServiceRequest $serviceRequest,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        Gate::authorize('complete', $serviceRequest);
        $completed = $academicAssistanceService->completeRequest($serviceRequest, $request->user());

        return response()->json([
            'message' => 'Service request completed.',
            'data' => $completed,
        ]);
    }

    public function downloadAttachment(
        RequestAttachment $attachment,
        AcademicAssistanceService $academicAssistanceService,
    ): StreamedResponse {
        Gate::authorize('downloadAttachment', $attachment);

        return $academicAssistanceService->downloadAttachment($attachment);
    }

    public function downloadDeliverable(
        ServiceDeliverable $deliverable,
        AcademicAssistanceService $academicAssistanceService,
    ): StreamedResponse {
        Gate::authorize('downloadDeliverable', $deliverable);

        return $academicAssistanceService->downloadDeliverable($deliverable);
    }
}
