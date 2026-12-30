<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CreativeStudio\Http\Requests\RequestDesignRevisionRequest;
use App\Modules\CreativeStudio\Http\Requests\RespondDesignQuotationRequest;
use App\Modules\CreativeStudio\Http\Requests\SubmitDesignRequest;
use App\Modules\CreativeStudio\Models\DesignAttachment;
use App\Modules\CreativeStudio\Models\DesignDeliverable;
use App\Modules\CreativeStudio\Models\DesignQuotation;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\CreativeStudio\Models\DesignService;
use App\Modules\CreativeStudio\Services\CreativeStudioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DesignRequestController extends Controller
{
    public function services(): JsonResponse
    {
        return response()->json([
            'data' => DesignService::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(
        SubmitDesignRequest $request,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        $designRequest = $creativeStudioService->submitRequest(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Design request submitted.',
            'data' => $designRequest,
        ], 201);
    }

    public function myRequests(Request $request): JsonResponse
    {
        $requests = DesignRequest::query()
            ->where('student_id', $request->user()->id)
            ->with(['service', 'assignedDesigner.user', 'latestQuotation.designer'])
            ->latest()
            ->paginate(15);

        return response()->json($requests);
    }

    public function show(DesignRequest $designRequest): JsonResponse
    {
        Gate::authorize('view', $designRequest);
        $designRequest->load([
            'student',
            'university',
            'service',
            'assignedDesigner.user',
            'attachments.uploader',
            'quotations.designer.user',
            'deliverables.designer.user',
            'revisions.requester',
        ]);

        return response()->json(['data' => $designRequest]);
    }

    public function respondToQuotation(
        RespondDesignQuotationRequest $request,
        DesignQuotation $quotation,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        $updatedQuotation = $creativeStudioService->respondToQuotation(
            $quotation,
            $request->user(),
            $request->string('status')->toString(),
        );

        return response()->json([
            'message' => 'Design quotation response recorded.',
            'data' => $updatedQuotation,
        ]);
    }

    public function requestRevision(
        RequestDesignRevisionRequest $request,
        DesignRequest $designRequest,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        $revision = $creativeStudioService->requestRevision(
            $designRequest,
            $request->user(),
            $request->string('feedback')->toString(),
        );

        return response()->json([
            'message' => 'Design revision requested.',
            'data' => $revision,
        ], 201);
    }

    public function complete(
        Request $request,
        DesignRequest $designRequest,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        Gate::authorize('complete', $designRequest);
        $completed = $creativeStudioService->completeRequest($designRequest, $request->user());

        return response()->json([
            'message' => 'Design request completed.',
            'data' => $completed,
        ]);
    }

    public function downloadAttachment(
        DesignAttachment $attachment,
        CreativeStudioService $creativeStudioService,
    ): StreamedResponse {
        Gate::authorize('downloadAttachment', $attachment);

        return $creativeStudioService->downloadAttachment($attachment);
    }

    public function downloadDeliverable(
        DesignDeliverable $deliverable,
        CreativeStudioService $creativeStudioService,
    ): StreamedResponse {
        Gate::authorize('downloadDeliverable', $deliverable);

        return $creativeStudioService->downloadDeliverable($deliverable);
    }
}
