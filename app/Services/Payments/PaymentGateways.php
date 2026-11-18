<?php

namespace App\Services\Payments;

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
     * @return array<string, array{key: string, label: string, description: string, enabled: bool}>
     */
    public function methods(): array
    {
        $methods = [
            self::MANUAL => [
                'key' => self::MANUAL,
                'label' => 'Manual invoice',
                'description' => 'Request an invoice and pay by bank transfer. An admin confirms the payment.',
                'enabled' => true,
            ],
        ];

        foreach ($this->gateways() as $key => $gateway) {
            $methods[$key] = [
                'key' => $key,
                'label' => $gateway->label(),
                'description' => $gateway->description(),
                'enabled' => $gateway->enabledByDefault(),
            ];
        }

        $stored = json_decode((string) Settings::get('payment_methods', ''), true);

        if (is_array($stored)) {
            foreach ($methods as $key => $method) {
                if (array_key_exists($key, $stored)) {
                    $methods[$key]['enabled'] = (bool) $stored[$key];
                }
            }
        }

        return $methods;
    }

    /**
     * @return array<string, array{key: string, label: string, description: string, enabled: bool}>
     */
    public function enabled(): array
    {
        return array_filter($this->methods(), fn (array $method) => $method['enabled']);
    }

    public function isEnabled(string $key): bool
    {
        return (bool) ($this->methods()[$key]['enabled'] ?? false);
    }

    public function find(string $key): ?PaymentGateway
    {
        return $this->gateways()[$key] ?? null;
    }
}
