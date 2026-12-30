<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CreativeStudio\Http\Requests\AdminDesignRequestIndexRequest;
use App\Modules\CreativeStudio\Http\Requests\AssignDesignerRequest;
use App\Modules\CreativeStudio\Http\Requests\RegisterDesignerRequest;
use App\Modules\CreativeStudio\Models\Designer;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\CreativeStudio\Services\CreativeStudioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudioAdminController extends Controller
{
    public function requests(AdminDesignRequestIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $requests = DesignRequest::query()
            ->with(['service', 'university', 'student', 'assignedDesigner.user', 'latestQuotation'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['service_id']), fn ($query) => $query->where('service_id', $filters['service_id']))
            ->when(isset($filters['university_id']), fn ($query) => $query->where('university_id', $filters['university_id']))
            ->latest()
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($requests);
    }

    public function designers(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        return response()->json(
            Designer::query()->with('user')->latest()->paginate(15),
        );
    }

    public function registerDesigner(
        RegisterDesignerRequest $request,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        $designer = $creativeStudioService->registerDesigner($request->validated());

        return response()->json([
            'message' => 'Designer registered and verified.',
            'data' => $designer,
        ], 201);
    }

    public function assignDesigner(
        AssignDesignerRequest $request,
        DesignRequest $designRequest,
        CreativeStudioService $creativeStudioService,
    ): JsonResponse {
        Gate::authorize('assignDesigner', $designRequest);
        $assignedRequest = $creativeStudioService->assignDesigner(
            $designRequest,
            $request->integer('designer_id'),
        );

        return response()->json([
            'message' => 'Designer assigned.',
            'data' => $assignedRequest,
        ]);
    }
}
