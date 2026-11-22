<?php

namespace App\Services\Domains;

use App\Support\Settings;
use App\Support\TransientCache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DomainAvailability
{
    /**
     * @return list<array{domain: string, cost_cents: int, price_cents: int, currency: string}>
     */
    public function search(string $query): array
    {
        $query = $this->normalizeQuery($query);

        if ($query === null) {
            throw new RuntimeException('Enter a valid domain name.');
        }

        return TransientCache::remember(
            'domains:availability:'.$query,
            fn () => $this->fetch($query),
            (int) (Settings::get('domains_search_ttl') ?? config('domains.search_ttl', 60)),
        );
    }

    /**
     * @return list<array{domain: string, cost_cents: int, price_cents: int, currency: string}>
     */
    private function fetch(string $query): array
    {
        $listUrl = (string) (Settings::get('domains_list_url') ?: config('domains.list_url'));
        $userAgent = (string) (Settings::get('domains_user_agent') ?: config('domains.user_agent', ''));
        $timeout = (int) (Settings::get('domains_timeout') ?? config('domains.timeout', 10));

        try {
            $response = Http::withHeaders([
                'Accept' => 'application/json, text/javascript, */*; q=0.01',
                'X-Requested-With' => 'XMLHttpRequest',
                'Referer' => $listUrl.'?search='.rawurlencode($query),
            ])
                ->withUserAgent($userAgent)
                ->timeout($timeout)
                ->get($listUrl, [
                    'search' => $query,
                    'format' => 'json',
                ])
                ->throw();

            $results = $response->json();
        } catch (\Throwable $e) {
            Log::warning('Domain availability lookup failed', [
                'query' => $query,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Domain search is unavailable right now. Please try again.');
        }

        if (! is_array($results)) {
            return [];
        }

        $markup = max(1.0, (float) (Settings::get('domains_markup') ?? config('domains.markup', 1.30)));

        $available = [];

        foreach ($results as $result) {
            if (! is_array($result) || ($result['status'] ?? null) !== 'available') {
                continue;
            }

            $domain = strtolower(trim((string) ($result['domain'] ?? '')));
            $price = $result['price'] ?? null;

            if ($domain === '' || ! is_numeric($price) || (float) $price <= 0) {
                continue;
            }

            $costCents = (int) round((float) $price * 100);

            $available[] = [
                'domain' => $domain,
                'cost_cents' => $costCents,
                'price_cents' => (int) round($costCents * $markup),
                'currency' => 'EUR',
            ];
        }

        usort($available, fn (array $a, array $b) => $a['price_cents'] <=> $b['price_cents']);

        return array_slice($available, 0, 100);
    }

    /**
     * @return array{domain: string, cost_cents: int, price_cents: int, currency: string}|null
     */
    public function quote(string $domain): ?array
    {
        $normalized = $this->normalizeQuery($domain);

        if ($normalized === null || ! str_contains($normalized, '.')) {
            return null;
        }

        foreach ($this->search($normalized) as $result) {
            if ($result['domain'] === $normalized) {
                return $result;
            }
        }

        return null;
    }

    public function normalizeQuery(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (str_contains($value, '://')) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        } elseif (str_contains($value, '/')) {
            $value = explode('/', $value, 2)[0];
        }

        $value = strtolower(trim($value, ". \t\n\r\0\x0B"));

        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        if ($value === '' || mb_strlen($value) > 253) {
            return null;
        }

        if (! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $value)) {
            return null;
        }

        return $value;
    }
}
