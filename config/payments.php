<?php

use App\Services\Payments\Gateways\SandboxGateway;

return [
    'gateways' => [
        SandboxGateway::KEY => SandboxGateway::class,
    ],
];
