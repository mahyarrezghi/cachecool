<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->databaseOk(),
            'cache' => $this->cacheOk(),
            'storage' => is_writable(storage_path()),
            'static_cache' => is_writable(public_path('static')) || is_writable(public_path()),
        ];

        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    private function databaseOk(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function cacheOk(): bool
    {
        try {
            $key = 'health:'.now()->timestamp;
            Cache::put($key, '1', 10);

            return Cache::get($key) === '1';
        } catch (\Throwable) {
            return false;
        }
    }
}
