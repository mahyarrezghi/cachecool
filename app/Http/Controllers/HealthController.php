<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->tokenMatches($request), 404);

        $checks = $this->checks();

        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    private function tokenMatches(Request $request): bool
    {
        $expected = (string) config('health.token');
        $given = (string) $request->header('X-Health-Token');

        return $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }

    /**
     * Probing is cheap but not free; repeated checks within 30 seconds reuse
     * the last result. If the cache itself fails, still report the real state.
     *
     * @return array<string, bool>
     */
    private function checks(): array
    {
        try {
            return Cache::remember('health:checks', 30, fn () => $this->runChecks());
        } catch (\Throwable) {
            return $this->runChecks();
        }
    }

    /**
     * @return array<string, bool>
     */
    private function runChecks(): array
    {
        return [
            'database' => $this->databaseOk(),
            'cache' => $this->cacheOk(),
            'storage' => is_writable(storage_path()),
            'static_cache' => is_writable(public_path('static')) || is_writable(public_path()),
        ];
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
            Cache::put('health:ping', '1', 10);

            return Cache::get('health:ping') === '1';
        } catch (\Throwable) {
            return false;
        }
    }
}
