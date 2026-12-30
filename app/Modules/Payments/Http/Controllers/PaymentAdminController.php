<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Services\AuditLogService;
use App\Modules\Payments\Http\Requests\AdminPaymentIndexRequest;
use App\Modules\Payments\Http\Requests\AdminPaymentRequest;
use App\Modules\Payments\Models\Commission;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PaymentAdminController extends Controller
{
    public function all(AdminPaymentIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $payments = Payment::query()
            ->with(['user:id,name,email', 'university', 'commission'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['method']), fn ($query) => $query->where('method', $filters['method']))
            ->when(isset($filters['payable_type']), fn ($query) => $query->where('payable_type', $filters['payable_type']))
            ->latest()
            ->paginate($filters['per_page'] ?? 20);

        return response()->json($payments);
    }

    public function confirmCash(
        AdminPaymentRequest $request,
        Payment $payment,
        PaymentService $paymentService,
        AuditLogService $auditLogService,
    ): JsonResponse {
        $completedPayment = DB::transaction(function () use (
            $request,
            $payment,
            $paymentService,
            $auditLogService,
        ): Payment {
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_unless($lockedPayment->method === 'cash', 422, 'Only cash payments can be manually confirmed.');
            abort_unless(in_array($lockedPayment->status, [
                Payment::STATUS_PENDING,
                Payment::STATUS_PROCESSING,
            ], true), 409, 'This payment cannot be confirmed from its current status.');
            $oldValues = [
                'status' => $lockedPayment->status,
                'paid_at' => $lockedPayment->paid_at?->toISOString(),
            ];
            $completed = $paymentService->markAsCompleted($lockedPayment, $request->user()->id, [
                'source' => 'admin_cash_confirmation',
            ]);
            $auditLogService->record(
                $request->user(),
                'payment.cash_confirmed',
                $completed,
                $oldValues,
                [
                    'status' => $completed->status,
                    'paid_at' => $completed->paid_at?->toISOString(),
                ],
                $request->ip(),
            );

            return $completed;
        });

        return response()->json([
            'message' => 'Cash payment confirmed.',
            'data' => $completedPayment,
        ]);
    }

    public function commissions(AdminPaymentRequest $request): JsonResponse
    {
        $summary = [
            'gross_amount' => (string) Commission::query()->sum('gross_amount'),
            'commission_amount' => (string) Commission::query()->sum('commission_amount'),
            'provider_net_amount' => (string) Commission::query()->sum('provider_net_amount'),
            'unsettled_amount' => (string) Commission::query()
                ->where('settlement_status', 'unsettled')
                ->sum('commission_amount'),
        ];
        $records = Commission::query()
            ->with(['payment.user:id,name,email', 'provider:id,name,email'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'summary' => $summary,
            'data' => $records,
        ]);
    }
}
