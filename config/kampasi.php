<?php

declare(strict_types=1);

return [
    'session_inactivity_minutes' => (int) env('KAMPASI_INACTIVITY_MINUTES', 30),
    'commissions' => [
        'academic_assistance' => 15.00,
        'creative_studio' => 15.00,
        'food_marketplace' => 10.00,
        'premium_subscription' => 100.00,
    ],
    'premium_subscription_price' => 3000.00,
    'payments' => [
        'webhook_secret' => env('KAMPASI_WEBHOOK_SECRET'),
    ],
];
