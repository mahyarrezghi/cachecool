<?php

use App\Services\Payments\Gateways\NowPaymentsGateway;
use App\Services\Payments\Gateways\SandboxGateway;

return [
    'gateways' => [
        SandboxGateway::KEY => SandboxGateway::class,
        NowPaymentsGateway::KEY => NowPaymentsGateway::class,
    ],

    'nowpayments' => [
        'api_key' => env('NOWPAYMENTS_API_KEY'),
        'ipn_secret' => env('NOWPAYMENTS_IPN_SECRET'),
        'sandbox' => (bool) env('NOWPAYMENTS_SANDBOX', false),
        'timeout' => (int) env('NOWPAYMENTS_TIMEOUT', 15),
    ],
];
