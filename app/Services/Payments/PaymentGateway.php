<?php

namespace App\Services\Payments;

use App\Models\Invoice;

interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    public function enabledByDefault(): bool;

    public function checkoutUrl(Invoice $invoice): string;
}
