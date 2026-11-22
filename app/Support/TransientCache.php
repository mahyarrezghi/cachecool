<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TransientCache
{
    private const PREFIX = 'transient:';

    public static function remember(string $key, Closure $callback, ?int $seconds = null): mixed
    {
        $cacheKey = self::PREFIX.$key;

        try {
            $cached = Cache::get($cacheKey);

            if (is_array($cached) && array_key_exists('value', $cached)) {
                return $cached['value'];
            }
        } catch (\Throwable $e) {
            Log::warning('Transient cache read failed', ['key' => $key, 'error' => $e->getMessage()]);

            return $callback();
        }

        $value = $callback();

        try {
            $ttl = max(1, $seconds ?? (int) config('transient.ttl', 60));
            Cache::put($cacheKey, ['value' => $value], now()->addSeconds($ttl));
        } catch (\Throwable $e) {
            Log::warning('Transient cache write failed', ['key' => $key, 'error' => $e->getMessage()]);
        }

        return $value;
    }

    public static function forget(string $key): void
    {
        Cache::forget(self::PREFIX.$key);
    }
}
