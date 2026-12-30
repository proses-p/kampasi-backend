<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AcademicAssistance\Http\Requests\AdminServiceRequestIndexRequest;
use App\Modules\AcademicAssistance\Http\Requests\AssignExpertRequest;
use App\Modules\AcademicAssistance\Http\Requests\RegisterExpertRequest;
use App\Modules\AcademicAssistance\Models\Expert;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicAssistance\Services\AcademicAssistanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssistanceAdminController extends Controller
{
    public function requests(AdminServiceRequestIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $requests = ServiceRequest::query()
            ->with(['service', 'university', 'student', 'assignedExpert.user', 'latestQuotation'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['service_id']), fn ($query) => $query->where('service_id', $filters['service_id']))
            ->when(isset($filters['university_id']), fn ($query) => $query->where('university_id', $filters['university_id']))
            ->latest()
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($requests);
    }

    public function experts(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        return response()->json(
            Expert::query()->with('user')->latest()->paginate(15),
        );
    }

    public function registerExpert(
        RegisterExpertRequest $request,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        $expert = $academicAssistanceService->registerExpert($request->validated());

        return response()->json([
            'message' => 'Expert registered and verified.',
            'data' => $expert,
        ], 201);
    }

    public function assignExpert(
        AssignExpertRequest $request,
        ServiceRequest $serviceRequest,
        AcademicAssistanceService $academicAssistanceService,
    ): JsonResponse {
        Gate::authorize('assignExpert', $serviceRequest);
        $assignedRequest = $academicAssistanceService->assignExpert(
            $serviceRequest,
            $request->integer('expert_id'),
        );

        return response()->json([
            'message' => 'Expert assigned.',
            'data' => $assignedRequest,
        ]);
    }
}
