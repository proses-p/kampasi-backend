<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Http\Requests\InitiatePaymentRequest;
use App\Modules\Payments\Http\Requests\PaymentCallbackRequest;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function initiate(
        InitiatePaymentRequest $request,
        PaymentService $paymentService,
    ): JsonResponse {
        $payment = $paymentService->initiatePayment($request->user(), $request->validated());
        $payment->load(['transactions', 'commission']);

        return response()->json([
            'message' => 'Payment initiated.',
            'data' => $payment,
        ], 201);
    }

    public function myPayments(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->where('user_id', $request->user()->id)
            ->with(['transactions', 'commission'])
            ->latest()
            ->paginate(15);

        return response()->json($payments);
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        abort_unless(
            (int) $payment->user_id === $request->user()->id || $request->user()->hasRole('admin'),
            403,
        );
        $payment->load(['user:id,name,email', 'university', 'verifier:id,name', 'transactions', 'commission']);

        return response()->json(['data' => $payment]);
    }

    public function webhook(
        PaymentCallbackRequest $request,
        PaymentService $paymentService,
    ): JsonResponse {
        $secret = config('kampasi.payments.webhook_secret');
        abort_if(! is_string($secret) || $secret === '', 503, 'Payment webhook secret is not configured.');
        abort_unless(hash_equals($secret, (string) $request->header('X-Webhook-Secret')), 403);

        $payment = $paymentService->processCallback($request->validated());

        return response()->json([
            'message' => 'Payment callback processed.',
            'data' => $payment,
        ]);
    }

    public function simulateSuccess(
        Request $request,
        Payment $payment,
        PaymentService $paymentService,
    ): JsonResponse {
        abort_if(app()->environment('production'), 404);
        abort_unless(
            (int) $payment->user_id === $request->user()->id || $request->user()->hasRole('admin'),
            403,
        );
        abort_unless($payment->method === 'mobile_money', 422, 'Only mobile money payments can be simulated.');

        $processedPayment = $paymentService->processCallback([
            'reference' => $payment->reference,
            'status' => Payment::STATUS_COMPLETED,
            'gateway_reference' => $payment->gateway_reference ?? 'SBX-'.$payment->reference,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ]);

        return response()->json([
            'message' => 'Sandbox payment marked as completed.',
            'data' => $processedPayment,
        ]);
    }
}
