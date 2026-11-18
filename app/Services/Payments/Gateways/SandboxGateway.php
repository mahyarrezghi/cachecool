<?php

namespace App\Services\Payments\Gateways;

use App\Models\Invoice;
use App\Services\Payments\PaymentGateway;

class SandboxGateway implements PaymentGateway
{
    public const KEY = 'sandbox';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Sandbox';
    }

    public function description(): string
    {
        return 'Simulated checkout for testing. No real payment is taken.';
    }

    public function enabledByDefault(): bool
    {
        return app()->environment('local');
    }

    public function checkoutUrl(Invoice $invoice): string
    {
        return route('billing.sandbox.show', $invoice);
    }
}
