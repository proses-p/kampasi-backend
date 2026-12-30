<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CreativeStudio\Http\Requests\CreateDesignQuotationRequest;
use App\Modules\CreativeStudio\Http\Requests\UploadDesignDeliverableRequest;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\CreativeStudio\Services\CreativeStudioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DesignerController extends Controller
{
    public function assignments(Request $request): JsonResponse
    {
        $designer = $request->user()->designerProfile()->first();
        abort_unless($designer !== null && $designer->is_verified, 403);

        $requests = $designer->assignedRequests()
            ->with(['service', 'university', 'student', 'latestQuotation'])
            ->latest()
            ->paginate(15);

        return response()->json($requests);
    }

    public function createQuotation(
        CreateDesignQuotationRequest $request,
        DesignRequest $designRequest,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        $quotation = $creativeStudioService->createQuotation(
            $designRequest,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Design quotation submitted.',
            'data' => $quotation,
        ], 201);
    }

    public function start(
        Request $request,
        DesignRequest $designRequest,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        Gate::authorize('start', $designRequest);
        $started = $creativeStudioService->startRequest($designRequest, $request->user());

        return response()->json([
            'message' => 'Design work started.',
            'data' => $started,
        ]);
    }

    public function uploadDeliverable(
        UploadDesignDeliverableRequest $request,
        DesignRequest $designRequest,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        $deliverable = $creativeStudioService->uploadDeliverable(
            $designRequest,
            $request->user(),
            $request->file('file'),
            $request->input('notes'),
        );

        return response()->json([
            'message' => 'Design deliverable uploaded.',
            'data' => $deliverable,
        ], 201);
    }
}
