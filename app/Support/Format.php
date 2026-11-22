<?php

namespace App\Support;

class Format
{
    public static function fileSize(int|float $bytes, int $precision = 1): string
    {
        $bytes = max(0, (float) $bytes);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;

        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }

        return ($index === 0 ? (string) (int) $bytes : number_format($bytes, $precision)).' '.$units[$index];
    }

    public static function currency(): string
    {
        return strtoupper((string) (Settings::get('billing_currency') ?: config('billing.currency', 'EUR')));
    }

    public static function money(int $cents, ?string $currency = null): string
    {
        $currency = strtoupper($currency ?? self::currency());

        $symbol = match ($currency) {
            'EUR' => '€',
            'USD' => '$',
            'GBP' => '£',
            default => null,
        };

        $amount = number_format($cents / 100, 2);

        return $symbol === null ? $currency.' '.$amount : $symbol.$amount;
    }
}
