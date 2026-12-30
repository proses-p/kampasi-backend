<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AcademicAssistance\Models\Expert;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\CreativeStudio\Models\Designer;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Notifications\Models\AuditLog;
use App\Modules\Payments\Models\Commission;
use App\Modules\Payments\Models\Payment;
use App\Modules\Universities\Models\Course;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $activeStatuses = [
            'submitted',
            'assigned',
            'quoted',
            'accepted',
            'in_progress',
            'delivered',
            'revision_requested',
        ];
        $summary = [
            'total_students' => User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'student'))
                ->count(),
            'active_library_materials' => AcademicMaterial::query()
                ->where('status', AcademicMaterial::STATUS_APPROVED)
                ->count(),
            'pending_approvals' => AcademicMaterial::query()
                ->where('status', AcademicMaterial::STATUS_PENDING)
                ->count()
                + University::query()->where('status', University::STATUS_PENDING)->count()
                + Programme::query()->where('status', Programme::STATUS_PENDING)->count()
                + Course::query()->where('status', Course::STATUS_PENDING)->count()
                + Expert::query()->where('is_verified', false)->count()
                + Designer::query()->where('is_verified', false)->count()
                + Vendor::query()->where('is_verified', false)->whereNull('rejection_reason')->count(),
            'active_service_requests' => ServiceRequest::query()->whereIn('status', $activeStatuses)->count(),
            'active_design_requests' => DesignRequest::query()->whereIn('status', $activeStatuses)->count(),
            'food_orders' => FoodOrder::query()->count(),
            'active_food_orders' => FoodOrder::query()
                ->whereIn('status', [
                    FoodOrder::STATUS_PENDING,
                    FoodOrder::STATUS_ACCEPTED,
                    FoodOrder::STATUS_PREPARING,
                    FoodOrder::STATUS_READY,
                ])
                ->count(),
            'total_gross_revenue' => (string) Payment::query()
                ->where('status', Payment::STATUS_COMPLETED)
                ->sum('amount'),
            'total_commissions_earned' => (string) Commission::query()->sum('commission_amount'),
        ];
        $recentAuditLogs = AuditLog::query()
            ->with('user:id,name')
            ->latest('created_at')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => $summary,
            'recent_audit_logs' => $recentAuditLogs,
        ]);
    }
}
