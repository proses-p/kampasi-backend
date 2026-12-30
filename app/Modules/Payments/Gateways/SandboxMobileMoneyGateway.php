<?php

declare(strict_types=1);

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Contracts\PaymentGatewayInterface;
use App\Modules\Payments\Models\Payment;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SandboxMobileMoneyGateway implements PaymentGatewayInterface
{
    public function initiatePush(Payment $payment): array
    {
        return [
            'status' => Payment::STATUS_PROCESSING,
            'gateway_reference' => 'SBX-'.Str::upper(Str::random(16)),
            'message' => 'Sandbox USSD push initiated.',
            'payment_reference' => $payment->reference,
            'phone_number' => $payment->phone_number,
        ];
    }

    public function verifyCallback(array $payload): array
    {
        $validator = validator($payload, [
            'reference' => ['required', 'string', 'max:255'],
            'status' => ['required', 'in:completed,failed'],
            'gateway_reference' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->toArray());
        }

        $validated = $validator->validated();

        return [
            'reference' => $validated['reference'],
            'status' => $validated['status'],
            'gateway_reference' => $validated['gateway_reference'] ?? null,
            'amount' => number_format((float) $validated['amount'], 2, '.', ''),
            'currency' => strtoupper($validated['currency']),
        ];
    }
}
