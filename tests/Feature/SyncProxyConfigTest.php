<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class SyncProxyConfigTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/traefik-'.uniqid());
        File::ensureDirectoryExists($this->dir);

        config([
            'sites.server_ip' => '203.0.113.10',
            'sites.traefik.dynamic_path' => $this->dir,
            'sites.traefik.cert_resolver' => 'le-http',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_it_writes_routers_for_verified_domains(): void
    {
        $dns = new FakeDnsResolver;
        $dns->a['www.acme.test'] = ['203.0.113.10'];
        $this->app->instance(DnsResolver::class, $dns);

        $site = Site::factory()->for(User::factory())->create([
            'custom_domain' => 'acme.test',
            'domain_verified_at' => now(),
            'domain_status' => 'awaiting_tls',
        ]);

        $this->artisan('domains:sync-proxy')->assertExitCode(0);

        $contents = (string) file_get_contents($this->dir.'/tenants.yml');

        $this->assertStringContainsString('tenant-'.$site->id.':', $contents);
        $this->assertStringContainsString('Host(`acme.test`) || Host(`www.acme.test`)', $contents);
        $this->assertStringContainsString('certResolver: le-http', $contents);
        $this->assertStringContainsString('- www.acme.test', $contents);
    }

    public function test_it_omits_www_when_it_does_not_point_at_the_server(): void
    {
        $this->app->instance(DnsResolver::class, new FakeDnsResolver);

        Site::factory()->for(User::factory())->create([
            'custom_domain' => 'acme.test',
            'domain_verified_at' => now(),
            'domain_status' => 'active',
        ]);

        $this->artisan('domains:sync-proxy')->assertExitCode(0);

        $contents = (string) file_get_contents($this->dir.'/tenants.yml');

        $this->assertStringContainsString('Host(`acme.test`)', $contents);
        $this->assertStringNotContainsString('www.acme.test', $contents);
    }

    public function test_it_removes_routers_when_no_domain_is_verified(): void
    {
        $file = $this->dir.'/tenants.yml';
        file_put_contents($file, 'stale');

        $this->artisan('domains:sync-proxy')->assertExitCode(0);

        $this->assertFileDoesNotExist($file);
    }
}
