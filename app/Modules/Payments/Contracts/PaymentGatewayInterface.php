<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Models\Payment;

interface PaymentGatewayInterface
{
    /**
     * @return array<string, mixed>
     */
    public function initiatePush(Payment $payment): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{reference: string, status: string, gateway_reference: string|null, amount: string, currency: string}
     */
    public function verifyCallback(array $payload): array;
}
