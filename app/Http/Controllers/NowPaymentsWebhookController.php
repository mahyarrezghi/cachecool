<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Billing\BillingService;
use App\Services\Payments\Gateways\NowPaymentsGateway;
use App\Services\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NowPaymentsWebhookController extends Controller
{
    public function __invoke(Request $request, NowPaymentsGateway $gateway, BillingService $billing): JsonResponse
    {
        $rawBody = $request->getContent();

        if (! $gateway->verifyIpnSignature($rawBody, (string) $request->header('x-nowpayments-sig', ''))) {
            Log::warning('NOWPayments IPN rejected: invalid signature', ['ip' => $request->ip()]);

            return response()->json(['error' => 'invalid signature'], 401);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'invalid payload'], 400);
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $invoice = $orderId === '' ? null : Invoice::query()->where('uuid', $orderId)->first();

        if (! $invoice) {
            Log::warning('NOWPayments IPN for an unknown order', ['order_id' => $orderId]);

            return response()->json(['ok' => true]);
        }

        $status = (string) ($payload['payment_status'] ?? '');

        if ($status !== 'finished') {
            Log::info('NOWPayments IPN status', ['invoice' => $invoice->id, 'status' => $status]);

            return response()->json(['ok' => true]);
        }

        $amountMatches = abs((float) ($payload['price_amount'] ?? 0) - $invoice->amount_cents / 100) <= 0.01;
        $currencyMatches = strtolower((string) ($payload['price_currency'] ?? '')) === strtolower((string) $invoice->currency);

        if (! $amountMatches || ! $currencyMatches) {
            Log::warning('NOWPayments IPN amount mismatch', [
                'invoice' => $invoice->id,
                'expected' => [$invoice->amount_cents / 100, $invoice->currency],
                'received' => [$payload['price_amount'] ?? null, $payload['price_currency'] ?? null],
            ]);

            return response()->json(['ok' => true]);
        }

        $paymentId = (string) ($payload['payment_id'] ?? '');

        if ($billing->markPaid($invoice, $paymentId === '' ? null : 'NP-'.$paymentId, NowPaymentsGateway::KEY)) {
            Audit::record('billing.invoice_paid', $invoice, [
                'number' => $invoice->number,
                'reference' => $paymentId,
                'method' => NowPaymentsGateway::KEY,
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
