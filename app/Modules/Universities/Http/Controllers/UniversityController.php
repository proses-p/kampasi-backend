<?php

declare(strict_types=1);

namespace App\Modules\Universities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Notifications\Services\AuditLogService;
use App\Modules\Universities\Http\Requests\AdminApprovalRequest;
use App\Modules\Universities\Http\Requests\ContributorEntriesRequest;
use App\Modules\Universities\Http\Requests\CoursesRequest;
use App\Modules\Universities\Http\Requests\StoreCourseRequest;
use App\Modules\Universities\Http\Requests\StoreProgrammeRequest;
use App\Modules\Universities\Http\Requests\StoreUniversityRequest;
use App\Modules\Universities\Models\Course;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

class UniversityController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => University::query()
                ->where('is_active', true)
                ->where('status', University::STATUS_APPROVED)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function programmes(University $university): JsonResponse
    {
        abort_unless(
            $university->is_active && $university->status === University::STATUS_APPROVED,
            404,
        );

        return response()->json([
            'data' => $university->programmes()
                ->where('status', Programme::STATUS_APPROVED)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function courses(CoursesRequest $request, Programme $programme): JsonResponse
    {
        abort_unless(
            $programme->status === Programme::STATUS_APPROVED
                && $programme->university()
                    ->where('is_active', true)
                    ->where('status', University::STATUS_APPROVED)
                    ->exists(),
            404,
        );

        $filters = $request->validated();
        $courses = $programme->courses()
            ->where('status', Course::STATUS_APPROVED)
            ->orderBy('year_of_study')
            ->orderBy('semester')
            ->orderBy('name');

        if (isset($filters['year_of_study'])) {
            $courses->where('year_of_study', $filters['year_of_study']);
        }

        if (isset($filters['semester'])) {
            $courses->where('semester', $filters['semester']);
        }

        return response()->json(['data' => $courses->get()]);
    }

    public function storeUniversity(StoreUniversityRequest $request): JsonResponse
    {
        $user = $request->user();
        $status = $user->hasRole('admin') ? University::STATUS_APPROVED : University::STATUS_PENDING;
        $university = University::query()->create([
            ...$request->validated(),
            'status' => $status,
            'submitted_by' => $user->id,
        ]);

        return response()->json([
            'message' => $status === University::STATUS_APPROVED
                ? 'University created.'
                : 'University submitted for approval.',
            'data' => $university,
        ], 201);
    }

    public function storeProgramme(
        StoreProgrammeRequest $request,
        University $university,
    ): JsonResponse {
        abort_unless(
            $university->is_active && $university->status === University::STATUS_APPROVED,
            422,
            'Programmes can only be added to an active, approved university.',
        );
        $user = $request->user();
        $status = $user->hasRole('admin') ? Programme::STATUS_APPROVED : Programme::STATUS_PENDING;
        $programme = $university->programmes()->create([
            ...$request->validated(),
            'status' => $status,
            'submitted_by' => $user->id,
        ]);

        return response()->json([
            'message' => $status === Programme::STATUS_APPROVED
                ? 'Programme created.'
                : 'Programme submitted for approval.',
            'data' => $programme,
        ], 201);
    }

    public function storeCourse(
        StoreCourseRequest $request,
        Programme $programme,
    ): JsonResponse {
        abort_unless(
            $programme->status === Programme::STATUS_APPROVED
                && $programme->university()
                    ->where('is_active', true)
                    ->where('status', University::STATUS_APPROVED)
                    ->exists(),
            422,
            'Courses can only be added to an approved programme.',
        );
        $user = $request->user();
        $status = $user->hasRole('admin') ? Course::STATUS_APPROVED : Course::STATUS_PENDING;
        $course = $programme->courses()->create([
            ...$request->validated(),
            'status' => $status,
            'submitted_by' => $user->id,
        ]);

        return response()->json([
            'message' => $status === Course::STATUS_APPROVED
                ? 'Course created.'
                : 'Course submitted for approval.',
            'data' => $course,
        ], 201);
    }

    public function myEntries(ContributorEntriesRequest $request): JsonResponse
    {
        $userId = $request->user()->id;

        return response()->json([
            'data' => [
                'universities' => University::query()->where('submitted_by', $userId)->latest()->get(),
                'programmes' => Programme::query()
                    ->where('submitted_by', $userId)
                    ->with('university:id,name,short_name')
                    ->latest()
                    ->get(),
                'courses' => Course::query()
                    ->where('submitted_by', $userId)
                    ->with('programme:id,name,code,university_id')
                    ->latest()
                    ->get(),
                'academic_materials' => AcademicMaterial::query()
                    ->where('uploaded_by', $userId)
                    ->with(['university:id,name,short_name', 'programme:id,name,code', 'course:id,name,code'])
                    ->latest()
                    ->get(),
                'vendors' => Vendor::query()
                    ->where('submitted_by', $userId)
                    ->with('university:id,name,short_name')
                    ->latest()
                    ->get(),
            ],
        ]);
    }

    public function pendingApprovals(AdminApprovalRequest $request): JsonResponse
    {
        $academicMaterials = AcademicMaterial::query()
            ->where('status', AcademicMaterial::STATUS_PENDING)
            ->with(['course', 'category', 'university', 'programme', 'uploader'])
            ->oldest()
            ->get();
        $universities = University::query()
            ->where('status', University::STATUS_PENDING)
            ->with('submitter:id,name,email')
            ->oldest()
            ->get();
        $programmes = Programme::query()
            ->where('status', Programme::STATUS_PENDING)
            ->with(['university:id,name,short_name', 'submitter:id,name,email'])
            ->oldest()
            ->get();
        $courses = Course::query()
            ->where('status', Course::STATUS_PENDING)
            ->with([
                'programme:id,name,code,university_id',
                'programme.university:id,name,short_name',
                'submitter:id,name,email',
            ])
            ->oldest()
            ->get();
        $vendors = Vendor::query()
            ->where('is_verified', false)
            ->whereNull('rejection_reason')
            ->with(['user:id,name,email', 'university:id,name,short_name', 'submitter:id,name,email'])
            ->oldest()
            ->get();

        return response()->json([
            'counts' => [
                'academic_materials' => $academicMaterials->count(),
                'universities' => $universities->count(),
                'programmes' => $programmes->count(),
                'courses' => $courses->count(),
                'vendors' => $vendors->count(),
                'total' => $academicMaterials->count()
                    + $universities->count()
                    + $programmes->count()
                    + $courses->count()
                    + $vendors->count(),
            ],
            'data' => [
                'academic_materials' => $academicMaterials,
                'universities' => $universities,
                'programmes' => $programmes,
                'courses' => $courses,
                'vendors' => $vendors,
            ],
        ]);
    }

    public function approveUniversity(
        AdminApprovalRequest $request,
        University $university,
        AuditLogService $auditLogService,
    ): JsonResponse {
        return $this->setApprovalStatus($request, $university, University::STATUS_APPROVED, $auditLogService);
    }

    public function rejectUniversity(
        AdminApprovalRequest $request,
        University $university,
        AuditLogService $auditLogService,
    ): JsonResponse {
        return $this->setApprovalStatus(
            $request,
            $university,
            University::STATUS_REJECTED,
            $auditLogService,
            $request->validated('rejection_reason'),
        );
    }

    public function approveProgramme(
        AdminApprovalRequest $request,
        Programme $programme,
        AuditLogService $auditLogService,
    ): JsonResponse {
        return $this->setApprovalStatus($request, $programme, Programme::STATUS_APPROVED, $auditLogService);
    }

    public function rejectProgramme(
        AdminApprovalRequest $request,
        Programme $programme,
        AuditLogService $auditLogService,
    ): JsonResponse {
        return $this->setApprovalStatus(
            $request,
            $programme,
            Programme::STATUS_REJECTED,
            $auditLogService,
            $request->validated('rejection_reason'),
        );
    }

    public function approveCourse(
        AdminApprovalRequest $request,
        Course $course,
        AuditLogService $auditLogService,
    ): JsonResponse {
        return $this->setApprovalStatus($request, $course, Course::STATUS_APPROVED, $auditLogService);
    }

    public function rejectCourse(
        AdminApprovalRequest $request,
        Course $course,
        AuditLogService $auditLogService,
    ): JsonResponse {
        return $this->setApprovalStatus(
            $request,
            $course,
            Course::STATUS_REJECTED,
            $auditLogService,
            $request->validated('rejection_reason'),
        );
    }

    private function setApprovalStatus(
        AdminApprovalRequest $request,
        Model $record,
        string $status,
        AuditLogService $auditLogService,
        ?string $rejectionReason = null,
    ): JsonResponse {
        $oldStatus = $record->getAttribute('status');
        $oldRejectionReason = $record->getAttribute('rejection_reason');
        $record->forceFill([
            'status' => $status,
            'rejection_reason' => $status === University::STATUS_REJECTED ? $rejectionReason : null,
        ])->save();
        $auditLogService->record(
            $request->user(),
            'universities.'.class_basename($record).'.'.$status,
            $record,
            ['status' => $oldStatus, 'rejection_reason' => $oldRejectionReason],
            ['status' => $status, 'rejection_reason' => $status === University::STATUS_REJECTED ? $rejectionReason : null],
            $request->ip(),
        );

        return response()->json([
            'message' => class_basename($record)." {$status}.",
            'data' => $record->fresh(),
        ]);
    }
}
