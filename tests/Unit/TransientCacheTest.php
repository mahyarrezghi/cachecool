<?php

namespace Tests\Unit;

use App\Support\TransientCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TransientCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_remember_runs_the_callback_only_once_within_the_ttl(): void
    {
        $calls = 0;

        $first = TransientCache::remember('example', function () use (&$calls) {
            $calls++;

            return 'value';
        }, 60);

        $second = TransientCache::remember('example', function () use (&$calls) {
            $calls++;

            return 'other';
        }, 60);

        $this->assertSame('value', $first);
        $this->assertSame('value', $second);
        $this->assertSame(1, $calls);
    }

    public function test_remember_caches_null_results(): void
    {
        $calls = 0;

        TransientCache::remember('null-value', function () use (&$calls) {
            $calls++;

            return null;
        }, 60);

        $result = TransientCache::remember('null-value', function () use (&$calls) {
            $calls++;

            return 'new';
        }, 60);

        $this->assertNull($result);
        $this->assertSame(1, $calls);
    }

    public function test_keys_are_isolated(): void
    {
        TransientCache::remember('one', fn () => 'first', 60);
        TransientCache::remember('two', fn () => 'second', 60);

        $this->assertSame('first', TransientCache::remember('one', fn () => 'changed', 60));
        $this->assertSame('second', TransientCache::remember('two', fn () => 'changed', 60));
    }

    public function test_values_expire_after_the_ttl(): void
    {
        $calls = 0;

        TransientCache::remember('expiring', function () use (&$calls) {
            $calls++;

            return 'value';
        }, 60);

        $this->travel(61)->seconds();

        TransientCache::remember('expiring', function () use (&$calls) {
            $calls++;

            return 'fresh';
        }, 60);

        $this->assertSame(2, $calls);
    }

    public function test_forget_forces_the_callback_to_run_again(): void
    {
        $calls = 0;

        TransientCache::remember('forgotten', function () use (&$calls) {
            $calls++;

            return 'old';
        }, 60);

        TransientCache::forget('forgotten');

        $result = TransientCache::remember('forgotten', function () use (&$calls) {
            $calls++;

            return 'new';
        }, 60);

        $this->assertSame('new', $result);
        $this->assertSame(2, $calls);
    }
}
