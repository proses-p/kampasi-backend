<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AcademicLibrary\Http\Requests\MaterialIndexRequest;
use App\Modules\AcademicLibrary\Http\Requests\StoreMaterialRequest;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\AcademicLibrary\Models\MaterialCategory;
use App\Modules\AcademicLibrary\Services\AcademicMaterialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AcademicMaterialController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => MaterialCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function index(MaterialIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $autoMatchProfileMissing = false;
        if ($request->boolean('auto_match')) {
            $profile = $request->user()?->studentProfile;
            if ($profile === null || $profile->programme_id === null) {
                $autoMatchProfileMissing = true;
            } else {
                $filters['programme_id'] = $profile->programme_id;
                $filters['year_of_study'] = $profile->current_year_of_study;
            }
        }

        $materials = AcademicMaterial::query()
            ->where('status', AcademicMaterial::STATUS_APPROVED)
            ->with(['course', 'category', 'university'])
            ->when($autoMatchProfileMissing, fn ($query) => $query->whereRaw('1 = 0'))
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when(isset($filters['university_id']), fn ($query) => $query->where('university_id', $filters['university_id']))
            ->when(isset($filters['programme_id']), fn ($query) => $query->where('programme_id', $filters['programme_id']))
            ->when(isset($filters['course_id']), fn ($query) => $query->where('course_id', $filters['course_id']))
            ->when(isset($filters['year_of_study']), function ($query) use ($filters): void {
                $query->whereHas('course', function ($courseQuery) use ($filters): void {
                    $courseQuery->where('year_of_study', $filters['year_of_study']);
                    if (isset($filters['programme_id'])) {
                        $courseQuery->where('programme_id', $filters['programme_id']);
                    }
                });
            })
            ->when(isset($filters['category_id']), fn ($query) => $query->where('category_id', $filters['category_id']))
            ->when(isset($filters['academic_year']), fn ($query) => $query->where('academic_year', $filters['academic_year']))
            ->when(array_key_exists('is_premium', $filters), fn ($query) => $query->where('is_premium', $filters['is_premium']))
            ->latest()
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($materials);
    }

    public function show(AcademicMaterial $material): JsonResponse
    {
        abort_unless($material->status === AcademicMaterial::STATUS_APPROVED, 404);
        $material->load(['course', 'category', 'university', 'programme']);

        return response()->json(['data' => $material]);
    }

    public function download(
        Request $request,
        AcademicMaterial $material,
        AcademicMaterialService $academicMaterialService,
    ): StreamedResponse {
        Gate::authorize('download', $material);

        return $academicMaterialService->download(
            $material,
            $request->user(),
            $request->ip(),
        );
    }

    public function store(
        StoreMaterialRequest $request,
        AcademicMaterialService $academicMaterialService,
    ): JsonResponse {
        $material = $academicMaterialService->create($request->user(), $request->validated());
        $material->load(['course', 'category', 'university', 'programme']);

        return response()->json([
            'message' => $material->status === AcademicMaterial::STATUS_APPROVED
                ? 'Material uploaded and approved.'
                : 'Material uploaded and pending review.',
            'data' => $material,
        ], 201);
    }

    public function mySubmissions(Request $request): JsonResponse
    {
        $materials = AcademicMaterial::query()
            ->where('uploaded_by', $request->user()->id)
            ->with(['course', 'category', 'university', 'approver'])
            ->latest()
            ->paginate(15);

        return response()->json($materials);
    }

    public function favorite(
        Request $request,
        AcademicMaterial $material,
        AcademicMaterialService $academicMaterialService,
    ): JsonResponse {
        Gate::authorize('view', $material);
        $favorited = $academicMaterialService->toggleFavorite($material, $request->user());

        return response()->json([
            'message' => $favorited ? 'Material added to favorites.' : 'Material removed from favorites.',
            'favorited' => $favorited,
        ]);
    }

    public function favorites(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $materials = AcademicMaterial::query()
            ->where('status', AcademicMaterial::STATUS_APPROVED)
            ->whereHas('favorites', fn ($query) => $query->where('user_id', $user->id))
            ->with(['course', 'category', 'university'])
            ->latest()
            ->paginate(15);

        return response()->json($materials);
    }
}
