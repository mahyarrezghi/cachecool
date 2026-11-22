<?php

namespace App\Services\Payments\Gateways;

use App\Models\Invoice;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class NowPaymentsGateway implements PaymentGateway
{
    public const KEY = 'nowpayments';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Crypto (NOWPayments)';
    }

    public function description(): string
    {
        return 'Pay with Bitcoin, Ethereum, USDT and other cryptocurrencies via NOWPayments.';
    }

    public function enabledByDefault(): bool
    {
        return false;
    }

    public function checkoutUrl(Invoice $invoice): string
    {
        $stored = $invoice->meta['nowpayments'] ?? null;

        if (is_array($stored)
            && is_string($stored['invoice_url'] ?? null)
            && (int) ($stored['amount_cents'] ?? 0) === $invoice->amount_cents
            && strtoupper((string) ($stored['currency'] ?? '')) === strtoupper((string) $invoice->currency)) {
            return $stored['invoice_url'];
        }

        $apiKey = trim((string) config('payments.nowpayments.api_key'));

        if ($apiKey === '') {
            throw new RuntimeException('Crypto payments are not configured yet. Please choose another method.');
        }

        try {
            $response = Http::withHeaders(['x-api-key' => $apiKey])
                ->asJson()
                ->timeout((int) config('payments.nowpayments.timeout', 15))
                ->post($this->baseUrl().'/v1/invoice', [
                    'price_amount' => round($invoice->amount_cents / 100, 2),
                    'price_currency' => strtolower((string) $invoice->currency),
                    'order_id' => $invoice->uuid,
                    'order_description' => $this->orderDescription($invoice),
                    'ipn_callback_url' => route('webhooks.nowpayments'),
                    'success_url' => route('billing.index'),
                    'cancel_url' => route('billing.index'),
                ])
                ->throw();

            $url = $response->json('invoice_url');
        } catch (\Throwable $e) {
            Log::warning('NOWPayments invoice creation failed', [
                'invoice' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Crypto payments are temporarily unavailable. Please choose another method.');
        }

        if (! is_string($url) || $url === '') {
            Log::warning('NOWPayments response did not include an invoice URL', ['invoice' => $invoice->id]);

            throw new RuntimeException('Crypto payments are temporarily unavailable. Please choose another method.');
        }

        $meta = $invoice->meta ?? [];
        $meta['nowpayments'] = [
            'invoice_id' => $response->json('id'),
            'invoice_url' => $url,
            'amount_cents' => $invoice->amount_cents,
            'currency' => $invoice->currency,
            'created_at' => now()->toIso8601String(),
        ];

        $invoice->forceFill(['meta' => $meta])->save();

        return $url;
    }

    public function verifyIpnSignature(string $rawBody, string $signature): bool
    {
        $secret = trim((string) config('payments.nowpayments.ipn_secret'));

        if ($secret === '' || $signature === '') {
            return false;
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return false;
        }

        $json = json_encode($this->sortRecursive($payload), JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $json, $secret), strtolower(trim($signature)));
    }

    private function orderDescription(Invoice $invoice): string
    {
        return mb_substr($invoice->number.' — '.$invoice->description(), 0, 200);
    }

    private function baseUrl(): string
    {
        return config('payments.nowpayments.sandbox')
            ? 'https://api-sandbox.nowpayments.io'
            : 'https://api.nowpayments.io';
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function sortRecursive(array $value): array
    {
        ksort($value);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortRecursive($item);
            }
        }

        return $value;
    }
}
