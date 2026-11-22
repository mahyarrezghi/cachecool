<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Support\Settings;

class PaymentGateways
{
    public const MANUAL = 'manual';

    /**
     * @return array<string, PaymentGateway>
     */
    public function gateways(): array
    {
        $gateways = [];

        foreach ((array) config('payments.gateways', []) as $class) {
            if (! is_string($class) || ! is_subclass_of($class, PaymentGateway::class)) {
                continue;
            }

            $gateway = app($class);
            $gateways[$gateway->key()] = $gateway;
        }

        return $gateways;
    }

    /**
     * @return array<string, array{key: string, label: string, description: string, enabled: bool, requires_billing: bool, blocked_countries: array<int, string>}>
     */
    public function methods(): array
    {
        $methods = [
            self::MANUAL => [
                'key' => self::MANUAL,
                'label' => 'Manual invoice',
                'description' => 'Request an invoice and pay by bank transfer. An admin confirms the payment.',
                'enabled' => true,
                'requires_billing' => false,
                'blocked_countries' => [],
            ],
        ];

        foreach ($this->gateways() as $key => $gateway) {
            $requirements = $this->requirements($key);

            $methods[$key] = [
                'key' => $key,
                'label' => $gateway->label(),
                'description' => $gateway->description(),
                'enabled' => $gateway->enabledByDefault(),
                'requires_billing' => $requirements['billing'],
                'blocked_countries' => $requirements['blocked_countries'],
            ];
        }

        $stored = $this->jsonSetting('payment_methods');

        foreach ($methods as $key => $method) {
            if (array_key_exists($key, $stored)) {
                $methods[$key]['enabled'] = (bool) $stored[$key];
            }
        }

        return $methods;
    }

    /**
     * @return array<string, array{key: string, label: string, description: string, enabled: bool, requires_billing: bool, blocked_countries: array<int, string>}>
     */
    public function enabled(?User $user = null): array
    {
        return array_filter(
            $this->methods(),
            fn (array $method) => $this->available($method, $user)
        );
    }

    public function isEnabled(string $key, ?User $user = null): bool
    {
        $method = $this->methods()[$key] ?? null;

        return $method !== null && $this->available($method, $user);
    }

    /**
     * Reason a method cannot be used by the given customer, if any.
     *
     * @return 'disabled'|'country'|'billing'|null
     */
    public function unavailableReason(string $key, User $user): ?string
    {
        $method = $this->methods()[$key] ?? null;

        if (! $method || ! $method['enabled']) {
            return 'disabled';
        }

        if ($this->blockedForCountry($method, $user)) {
            return 'country';
        }

        if ($method['requires_billing'] && ! $user->hasBillingDetails()) {
            return 'billing';
        }

        return null;
    }

    /**
     * @return array{billing: bool, blocked_countries: array<int, string>}
     */
    public function requirements(string $key): array
    {
        $default = (array) config('payments.requirements.'.$key, []);

        $billing = (bool) ($default['billing'] ?? false);
        $blocked = $this->normalizeCodes((array) ($default['blocked_countries'] ?? []));

        $billingOverrides = $this->jsonSetting('payment_requires_billing');

        if (array_key_exists($key, $billingOverrides)) {
            $billing = (bool) $billingOverrides[$key];
        }

        $countryOverrides = $this->jsonSetting('payment_blocked_countries');

        if (array_key_exists($key, $countryOverrides)) {
            $blocked = $this->normalizeCodes((array) $countryOverrides[$key]);
        }

        return ['billing' => $billing, 'blocked_countries' => $blocked];
    }

    public function find(string $key): ?PaymentGateway
    {
        return $this->gateways()[$key] ?? null;
    }

    /**
     * @param  array{enabled: bool, requires_billing: bool, blocked_countries: array<int, string>}  $method
     */
    private function available(array $method, ?User $user): bool
    {
        if (! $method['enabled']) {
            return false;
        }

        if ($user === null) {
            return true;
        }

        if ($this->blockedForCountry($method, $user)) {
            return false;
        }

        return ! $method['requires_billing'] || $user->hasBillingDetails();
    }

    /**
     * @param  array{blocked_countries: array<int, string>}  $method
     */
    private function blockedForCountry(array $method, User $user): bool
    {
        $country = strtoupper(trim((string) $user->billing_country));

        return $country !== '' && in_array($country, $method['blocked_countries'], true);
    }

    /**
     * @param  array<mixed>  $codes
     * @return array<int, string>
     */
    private function normalizeCodes(array $codes): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($code) => is_string($code) ? strtoupper(trim($code)) : '',
            $codes
        ))));
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonSetting(string $key): array
    {
        $decoded = json_decode((string) Settings::get($key, ''), true);

        return is_array($decoded) ? $decoded : [];
    }
}
