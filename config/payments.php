<?php

use App\Services\Payments\Gateways\NowPaymentsGateway;
use App\Services\Payments\Gateways\SandboxGateway;

return [
    'gateways' => [
        SandboxGateway::KEY => SandboxGateway::class,
        NowPaymentsGateway::KEY => NowPaymentsGateway::class,
    ],

    /**
     * Per-gateway defaults. Admins can override these under Admin → Settings →
     * Billing; stored overrides take precedence over these values.
     *
     * billing: customers must complete their billing details before using it.
     * blocked_countries: ISO 3166-1 alpha-2 codes where the gateway is hidden.
     */
    'requirements' => [
        SandboxGateway::KEY => [
            'billing' => false,
            'blocked_countries' => [],
        ],
        NowPaymentsGateway::KEY => [
            'billing' => false,
            'blocked_countries' => [],
        ],
    ],

    'nowpayments' => [
        'api_key' => env('NOWPAYMENTS_API_KEY'),
        'ipn_secret' => env('NOWPAYMENTS_IPN_SECRET'),
        'sandbox' => (bool) env('NOWPAYMENTS_SANDBOX', false),
        'timeout' => (int) env('NOWPAYMENTS_TIMEOUT', 15),
    ],
];
