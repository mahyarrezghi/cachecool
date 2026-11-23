<?php

namespace App\Services\Payments\Gateways;

use App\Models\Invoice;
use App\Services\Payments\DeferredCheckoutGateway;
use App\Services\Payments\PaymentGateway;
use App\Support\Settings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class Card2CryptoGateway implements DeferredCheckoutGateway, PaymentGateway
{
    public const KEY = 'card2crypto';

    /**
     * Card2Crypto accepts these fiat currencies on its hosted page.
     */
    private const CURRENCIES = ['USD', 'EUR', 'CAD', 'INR'];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Card & Crypto (Card2Crypto)';
    }

    public function description(): string
    {
        return 'Pay by card, Apple Pay, Google Pay, SEPA/ACH transfer or crypto via Card2Crypto.';
    }

    public function enabledByDefault(): bool
    {
        return false;
    }

    public function checkoutUrl(Invoice $invoice): string
    {
        $wallet = $this->payoutWallet();

        if ($wallet === '') {
            throw new RuntimeException('Card payments are not configured yet. Please choose another method.');
        }

        $currency = strtoupper((string) $invoice->currency);

        if (! in_array($currency, self::CURRENCIES, true)) {
            throw new RuntimeException('Card2Crypto does not support '.$currency.' payments. Please choose another method.');
        }

        $stored = $invoice->meta[self::KEY] ?? null;

        if (is_array($stored)
            && is_string($stored['payment_url'] ?? null)
            && (int) ($stored['amount_cents'] ?? 0) === $invoice->amount_cents
            && strtoupper((string) ($stored['currency'] ?? '')) === $currency) {
            return $stored['payment_url'];
        }

        $startedAt = microtime(true);

        try {
            $response = $this->client()
                ->get($this->apiUrl().'/control/wallet.php', [
                    'address' => $wallet,
                    'callback' => route('webhooks.card2crypto', ['order' => $invoice->uuid]),
                ])
                ->throw();

            $addressIn = $response->json('address_in');
            $polygonAddressIn = $response->json('polygon_address_in');
            $ipnToken = $response->json('ipn_token');
        } catch (\Throwable $e) {
            Log::warning('Card2Crypto wallet creation failed', [
                'invoice' => $invoice->id,
                'ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Card payments are temporarily unavailable. Please choose another method.');
        }

        if (! is_string($addressIn) || $addressIn === ''
            || ! is_string($polygonAddressIn) || $polygonAddressIn === ''
            || ! is_string($ipnToken) || $ipnToken === '') {
            Log::warning('Card2Crypto response was missing wallet details', ['invoice' => $invoice->id]);

            throw new RuntimeException('Card payments are temporarily unavailable. Please choose another method.');
        }

        // address_in is already percent-encoded by the API, so it is appended as-is.
        $query = http_build_query([
            'amount' => number_format($invoice->amount_cents / 100, 2, '.', ''),
            'email' => (string) $invoice->user->email,
            'currency' => $currency,
        ], '', '&', PHP_QUERY_RFC3986);

        $paymentUrl = 'https://pay.card2crypto.org/pay.php?address='.$addressIn.'&'.$query;

        $meta = $invoice->meta ?? [];
        $meta[self::KEY] = [
            'address_in' => $addressIn,
            'polygon_address_in' => $polygonAddressIn,
            'ipn_token' => $ipnToken,
            'payment_url' => $paymentUrl,
            'amount_cents' => $invoice->amount_cents,
            'currency' => $currency,
            'created_at' => now()->toIso8601String(),
        ];

        $invoice->forceFill(['meta' => $meta])->save();

        return $paymentUrl;
    }

    /**
     * Confirm the payment server-side. The callback itself is an unsigned GET,
     * so it is never trusted on its own.
     *
     * ponytail: one status check per callback, well below their "casual use" limit.
     */
    public function verifyPayment(string $ipnToken): bool
    {
        $response = $this->client()
            ->get('https://card2crypto.org/control/payment-status.php', ['ipn_token' => $ipnToken])
            ->throw();

        return strtolower((string) $response->json('status')) === 'paid';
    }

    /**
     * Card2Crypto is behind Cloudflare; from some networks IPv6 hangs while
     * IPv4 works, and the socket needs an explicit connect timeout.
     */
    private function client(): PendingRequest
    {
        return Http::connectTimeout(5)
            ->timeout(max(1, (int) config('payments.card2crypto.timeout', 15)))
            ->withOptions(['force_ip_resolve' => 'v4']);
    }

    private function payoutWallet(): string
    {
        return trim((string) (Settings::get('card2crypto_wallet') ?: config('payments.card2crypto.wallet')));
    }

    private function apiUrl(): string
    {
        return 'https://api.card2crypto.org';
    }
}
