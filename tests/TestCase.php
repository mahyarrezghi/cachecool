<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sites.static_cache.enabled' => true,
            'sites.static_cache.path' => storage_path('framework/testing/static'),
        ]);

        File::deleteDirectory(config('sites.static_cache.path'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(config('sites.static_cache.path'));

        parent::tearDown();
    }
}
