<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Payments\Contracts\PaymentGatewayInterface;
use App\Modules\Payments\Models\Commission;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function initiatePayment(User $user, array $attributes): Payment
    {
        $payment = DB::transaction(function () use (
            $user,
            $attributes,
        ): Payment {
            [$payableType, $payableId, $amount, $universityId] = $this->resolvePayable($user, $attributes);
            if ($payableId !== null) {
                abort_if(
                    Payment::query()
                        ->where('payable_type', $payableType)
                        ->where('payable_id', $payableId)
                        ->whereIn('status', [
                            Payment::STATUS_PENDING,
                            Payment::STATUS_PROCESSING,
                            Payment::STATUS_COMPLETED,
                        ])
                        ->exists(),
                    409,
                    'A payment already exists for this payable.',
                );
            }

            $year = now()->format('Y');
            $payment = Payment::query()->create([
                'reference' => 'KMP-PAY-'.$year.'-TMP-'.Str::uuid(),
                'user_id' => $user->id,
                'university_id' => $universityId,
                'payable_type' => $payableType,
                'payable_id' => $payableId,
                'amount' => $amount,
                'currency' => 'TZS',
                'method' => $attributes['method'],
                'provider' => $attributes['method'] === 'cash'
                    ? 'cash'
                    : $attributes['provider'],
                'phone_number' => $attributes['method'] === 'mobile_money'
                    ? $attributes['phone_number']
                    : null,
                'status' => Payment::STATUS_PENDING,
            ]);
            $payment->reference = 'KMP-PAY-'.$year.str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
            $payment->save();
            $payment->transactions()->create([
                'event' => 'initiated',
                'payload' => [
                    'method' => $payment->method,
                    'provider' => $payment->provider,
                    'phone_number' => $payment->phone_number,
                ],
                'created_at' => now(),
            ]);

            return $payment;
        });

        if ($payment->method === 'mobile_money') {
            try {
                $gatewayResponse = $this->gateway->initiatePush($payment);
            } catch (Throwable $exception) {
                DB::transaction(function () use ($payment, $exception): void {
                    $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                    $lockedPayment->update(['status' => Payment::STATUS_FAILED]);
                    $lockedPayment->transactions()->create([
                        'event' => 'failed',
                        'payload' => ['message' => $exception->getMessage()],
                        'created_at' => now(),
                    ]);
                });

                throw $exception;
            }

            DB::transaction(function () use ($payment, $gatewayResponse): void {
                $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                $lockedPayment->update([
                    'status' => Payment::STATUS_PROCESSING,
                    'gateway_reference' => $gatewayResponse['gateway_reference'] ?? null,
                ]);
                $lockedPayment->transactions()->create([
                    'event' => 'initiated',
                    'gateway_reference' => $gatewayResponse['gateway_reference'] ?? null,
                    'payload' => $gatewayResponse,
                    'created_at' => now(),
                ]);
            });
        }

        return $payment->fresh(['transactions', 'user', 'university']);
    }

    /**
     * @param  array<string, mixed>|null  $rawPayload
     */
    public function markAsCompleted(Payment $payment, ?int $verifiedBy = null, ?array $rawPayload = null): Payment
    {
        return DB::transaction(function () use ($payment, $verifiedBy, $rawPayload): Payment {
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($lockedPayment->status === Payment::STATUS_COMPLETED) {
                return $lockedPayment->fresh(['commission', 'transactions', 'user']);
            }

            abort_unless(in_array($lockedPayment->status, [
                Payment::STATUS_PENDING,
                Payment::STATUS_PROCESSING,
            ], true), 409, 'This payment cannot be completed from its current status.');

            $lockedPayment->update([
                'status' => Payment::STATUS_COMPLETED,
                'paid_at' => now(),
                'verified_by' => $verifiedBy,
            ]);
            $lockedPayment->transactions()->create([
                'event' => 'verified',
                'gateway_reference' => $lockedPayment->gateway_reference,
                'payload' => $rawPayload,
                'created_at' => now(),
            ]);

            [$module, $providerUserId] = $this->settlementDetails($lockedPayment);
            $rate = (float) $this->settingValue(
                $module,
                config("kampasi.commissions.{$module}", 0),
            );
            $grossAmount = (float) $lockedPayment->amount;
            $commissionAmount = round($grossAmount * $rate / 100, 2);
            $providerNetAmount = round($grossAmount - $commissionAmount, 2);

            Commission::query()->firstOrCreate(
                ['payment_id' => $lockedPayment->id],
                [
                    'provider_user_id' => $providerUserId,
                    'module' => $module,
                    'gross_amount' => number_format($grossAmount, 2, '.', ''),
                    'commission_rate' => number_format($rate, 2, '.', ''),
                    'commission_amount' => number_format($commissionAmount, 2, '.', ''),
                    'provider_net_amount' => number_format($providerNetAmount, 2, '.', ''),
                    'settlement_status' => 'unsettled',
                ],
            );

            $this->completePayable($lockedPayment);
            $this->dispatchPaymentNotifications($lockedPayment, $providerUserId);

            return $lockedPayment->fresh(['commission', 'transactions', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function processCallback(array $payload): Payment
    {
        $verified = $this->gateway->verifyCallback($payload);
        $payment = Payment::query()->where('reference', $verified['reference'])->firstOrFail();
        abort_unless($payment->method === 'mobile_money', 422, 'Only mobile money payments accept gateway callbacks.');
        abort_unless($payment->currency === $verified['currency'], 422, 'The callback currency does not match.');
        abort_unless(
            $this->toMinorUnits((string) $payment->amount) === $this->toMinorUnits($verified['amount']),
            422,
            'The callback amount does not match the payment.',
        );
        abort_unless(
            $payment->gateway_reference === null
                || $payment->gateway_reference === $verified['gateway_reference'],
            422,
            'The callback gateway reference does not match.',
        );

        return DB::transaction(function () use ($payment, $payload, $verified): Payment {
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $lockedPayment->transactions()->create([
                'event' => 'callback_received',
                'gateway_reference' => $verified['gateway_reference'],
                'payload' => $payload,
                'created_at' => now(),
            ]);
            if ($verified['gateway_reference'] !== null && $lockedPayment->gateway_reference === null) {
                $lockedPayment->update(['gateway_reference' => $verified['gateway_reference']]);
            }

            if ($verified['status'] === Payment::STATUS_COMPLETED) {
                return $this->markAsCompleted($lockedPayment, null, $payload);
            }

            if ($lockedPayment->status !== Payment::STATUS_COMPLETED) {
                $lockedPayment->update(['status' => Payment::STATUS_FAILED]);
                $lockedPayment->transactions()->create([
                    'event' => 'failed',
                    'gateway_reference' => $verified['gateway_reference'],
                    'payload' => $payload,
                    'created_at' => now(),
                ]);
            }

            return $lockedPayment->fresh(['transactions', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: string, 1: int|null, 2: string, 3: int|null}
     */
    private function resolvePayable(User $user, array $attributes): array
    {
        $type = match ($attributes['payable_type']) {
            'ServiceRequest', 'service_request' => ServiceRequest::class,
            'DesignRequest', 'design_request' => DesignRequest::class,
            'FoodOrder', 'food_order' => FoodOrder::class,
            'PremiumSubscription', 'premium_subscription' => 'premium_subscription',
            default => abort(422, 'Unsupported payable type.'),
        };

        if ($type === 'premium_subscription') {
            abort_unless($user->hasRole('student'), 403);
            $studentProfile = $user->studentProfile()->lockForUpdate()->firstOrFail();

            return [
                $type,
                null,
                number_format(
                    (float) $this->settingValue(
                        'premium_monthly_price',
                        config('kampasi.premium_subscription_price', 3000),
                    ),
                    2,
                    '.',
                    '',
                ),
                $studentProfile->university_id,
            ];
        }

        $payable = match ($type) {
            ServiceRequest::class => ServiceRequest::query()->lockForUpdate()->findOrFail($attributes['payable_id']),
            DesignRequest::class => DesignRequest::query()->lockForUpdate()->findOrFail($attributes['payable_id']),
            FoodOrder::class => FoodOrder::query()->lockForUpdate()->findOrFail($attributes['payable_id']),
        };

        if ($payable instanceof ServiceRequest) {
            abort_unless((int) $payable->student_id === $user->id, 403);
            abort_unless(
                $payable->status === ServiceRequest::STATUS_ACCEPTED && $payable->agreed_price !== null,
                409,
                'The service request is not ready for payment.',
            );

            return [$type, $payable->id, (string) $payable->agreed_price, $payable->university_id];
        }

        if ($payable instanceof DesignRequest) {
            abort_unless((int) $payable->student_id === $user->id, 403);
            abort_unless(
                $payable->status === DesignRequest::STATUS_ACCEPTED && $payable->agreed_price !== null,
                409,
                'The design request is not ready for payment.',
            );

            return [$type, $payable->id, (string) $payable->agreed_price, $payable->university_id];
        }

        abort_unless((int) $payable->student_id === $user->id, 403);
        abort_unless(in_array($payable->status, [
            FoodOrder::STATUS_PENDING,
            FoodOrder::STATUS_ACCEPTED,
        ], true) && $payable->payment_status === 'unpaid', 409, 'The food order is not ready for payment.');

        return [$type, $payable->id, (string) $payable->total_amount, $payable->university_id];
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function settlementDetails(Payment $payment): array
    {
        if ($payment->payable_type === ServiceRequest::class) {
            $request = ServiceRequest::query()->with('assignedExpert')->findOrFail($payment->payable_id);

            return ['academic_assistance', $request->assignedExpert === null ? null : (int) $request->assignedExpert->user_id];
        }

        if ($payment->payable_type === DesignRequest::class) {
            $request = DesignRequest::query()->with('assignedDesigner')->findOrFail($payment->payable_id);

            return ['creative_studio', $request->assignedDesigner === null ? null : (int) $request->assignedDesigner->user_id];
        }

        if ($payment->payable_type === FoodOrder::class) {
            $order = FoodOrder::query()->with('vendor')->findOrFail($payment->payable_id);

            return ['food_marketplace', (int) $order->vendor->user_id];
        }

        return ['premium_subscription', null];
    }

    private function completePayable(Payment $payment): void
    {
        if ($payment->payable_type === ServiceRequest::class) {
            $request = ServiceRequest::query()->lockForUpdate()->findOrFail($payment->payable_id);
            if ($request->status === ServiceRequest::STATUS_IN_PROGRESS) {
                return;
            }
            abort_unless($request->status === ServiceRequest::STATUS_ACCEPTED, 409);
            $request->update(['status' => ServiceRequest::STATUS_IN_PROGRESS]);

            return;
        }

        if ($payment->payable_type === DesignRequest::class) {
            $request = DesignRequest::query()->lockForUpdate()->findOrFail($payment->payable_id);
            if ($request->status === DesignRequest::STATUS_IN_PROGRESS) {
                return;
            }
            abort_unless($request->status === DesignRequest::STATUS_ACCEPTED, 409);
            $request->update(['status' => DesignRequest::STATUS_IN_PROGRESS]);

            return;
        }

        if ($payment->payable_type === FoodOrder::class) {
            $order = FoodOrder::query()->lockForUpdate()->findOrFail($payment->payable_id);
            $order->update(['payment_status' => 'paid']);

            return;
        }

        $profile = $payment->user->studentProfile()->firstOrFail();
        $profile->update([
            'is_premium' => true,
            'premium_expires_at' => now()->addDays(30),
        ]);
    }

    private function dispatchPaymentNotifications(Payment $payment, ?int $providerUserId): void
    {
        $data = [
            'payment_id' => $payment->id,
            'reference' => $payment->reference,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ];
        $this->notificationService->notify(
            $payment->user,
            'Payment completed',
            "Payment {$payment->reference} was completed successfully.",
            'payment',
            $data,
        );

        if ($providerUserId !== null && $providerUserId !== $payment->user_id) {
            $provider = User::query()->find($providerUserId);
            if ($provider !== null) {
                $this->notificationService->notify(
                    $provider,
                    'Payment received',
                    "Payment for {$payment->reference} was completed.",
                    'payment',
                    $data,
                );
            }
        }
    }

    private function toMinorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function settingValue(string $key, mixed $fallback): mixed
    {
        return PlatformSetting::query()->where('key', $key)->value('value') ?? $fallback;
    }
}
