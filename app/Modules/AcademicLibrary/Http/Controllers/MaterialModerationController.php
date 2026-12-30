<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AcademicLibrary\Http\Requests\RejectMaterialRequest;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MaterialModerationController extends Controller
{
    public function pending(): JsonResponse
    {
        Gate::authorize('viewAny', AcademicMaterial::class);

        $materials = AcademicMaterial::query()
            ->where('status', AcademicMaterial::STATUS_PENDING)
            ->with(['course', 'category', 'university', 'programme', 'uploader'])
            ->oldest()
            ->paginate(15);

        return response()->json($materials);
    }

    public function approve(Request $request, AcademicMaterial $material): JsonResponse
    {
        Gate::authorize('approve', $material);

        $material->forceFill([
            'status' => AcademicMaterial::STATUS_APPROVED,
            'rejection_reason' => null,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();
        $material->load(['course', 'category', 'university', 'approver']);

        return response()->json([
            'message' => 'Material approved.',
            'data' => $material,
        ]);
    }

    public function reject(RejectMaterialRequest $request, AcademicMaterial $material): JsonResponse
    {
        $material->forceFill([
            'status' => AcademicMaterial::STATUS_REJECTED,
            'rejection_reason' => $request->string('rejection_reason')->toString(),
            'approved_by' => null,
            'approved_at' => null,
        ])->save();
        $material->load(['course', 'category', 'university', 'uploader']);

        return response()->json([
            'message' => 'Material rejected.',
            'data' => $material,
        ]);
    }
}
