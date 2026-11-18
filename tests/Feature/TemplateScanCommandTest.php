<?php

namespace Tests\Feature;

use App\Services\Sites\StaticPageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TemplateScanCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_clears_caches_and_reports_templates(): void
    {
        $cacheDir = app(StaticPageCache::class)->basePath().'/demo.example.com';
        File::ensureDirectoryExists($cacheDir);
        File::put($cacheDir.'/index.html', '<html></html>');

        $this->artisan('templates:scan')
            ->expectsOutputToContain('northwind')
            ->assertSuccessful();

        $this->assertDirectoryDoesNotExist($cacheDir);
    }
}
