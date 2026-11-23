<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Billing\BillingService;
use App\Services\Payments\Gateways\Card2CryptoGateway;
use App\Services\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class Card2CryptoWebhookController extends Controller
{
    public function __invoke(Request $request, Card2CryptoGateway $gateway, BillingService $billing): JsonResponse
    {
        $orderId = (string) $request->query('order', '');
        $invoice = $orderId === '' ? null : Invoice::query()->where('uuid', $orderId)->first();

        if (! $invoice) {
            Log::warning('Card2Crypto callback for an unknown order', ['order_id' => $orderId]);

            return response()->json(['ok' => true]);
        }

        $meta = $invoice->meta[Card2CryptoGateway::KEY] ?? null;

        if (! is_array($meta) || ! is_string($meta['polygon_address_in'] ?? null) || ! is_string($meta['ipn_token'] ?? null)) {
            Log::warning('Card2Crypto callback for an invoice without a wallet', ['invoice' => $invoice->id]);

            return response()->json(['ok' => true]);
        }

        $addressMatches = hash_equals(
            strtolower($meta['polygon_address_in']),
            strtolower((string) $request->query('address_in', '')),
        );

        if (! $addressMatches) {
            Log::warning('Card2Crypto callback address mismatch', ['invoice' => $invoice->id]);

            return response()->json(['ok' => true]);
        }

        if (! $invoice->isPending()) {
            return response()->json(['ok' => true]);
        }

        try {
            $paid = $gateway->verifyPayment($meta['ipn_token']);
        } catch (\Throwable $e) {
            Log::warning('Card2Crypto status check failed', [
                'invoice' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'verification unavailable'], 503);
        }

        if (! $paid) {
            Log::info('Card2Crypto callback but payment is not settled yet', ['invoice' => $invoice->id]);

            return response()->json(['ok' => true]);
        }

        $txid = trim((string) $request->query('txid_in', ''));
        $reference = $txid === '' ? 'C2C-'.$invoice->uuid : 'C2C-'.$txid;

        if ($billing->markPaid($invoice, $reference, Card2CryptoGateway::KEY)) {
            Audit::record('billing.invoice_paid', $invoice, [
                'number' => $invoice->number,
                'reference' => $reference,
                'method' => Card2CryptoGateway::KEY,
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
