<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SyncDnsZonesTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    private string $zones;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = storage_path('framework/testing/dns-'.uniqid());
        $this->zones = $this->base.'/clients';
        $this->config = $this->base.'/named.conf.zones';

        File::ensureDirectoryExists($this->zones);

        config([
            'sites.domain' => 'cache.cool',
            'sites.nameservers' => ['ns1.cache.cool', 'ns2.cache.cool'],
            'sites.server_ip' => '203.0.113.10',
            'sites.dns.zones_path' => $this->zones,
            'sites.dns.config_path' => $this->config,
            'sites.dns.zone_file_prefix' => '/var/lib/bind/zones/clients',
            'sites.dns.reload_command' => null,
            'sites.dns.soa_email' => 'admin.cache.cool',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_it_creates_rewrites_and_removes_client_zones(): void
    {
        $site = Site::factory()->for(User::factory())->create(['custom_domain' => 'acme.test']);

        $this->artisan('domains:sync-dns')->assertExitCode(0);

        $zone = $this->zones.'/acme.test.zone';
        $this->assertFileExists($zone);

        $contents = (string) file_get_contents($zone);
        $this->assertStringContainsString('IN  NS  ns1.cache.cool.', $contents);
        $this->assertStringContainsString('@   IN  A   203.0.113.10', $contents);
        $this->assertStringContainsString('www IN  A   203.0.113.10', $contents);

        $generated = (string) file_get_contents($this->config);
        $this->assertStringContainsString('zone "acme.test"', $generated);
        $this->assertStringContainsString('file "/var/lib/bind/zones/clients/acme.test.zone"', $generated);

        $this->artisan('domains:sync-dns')->assertExitCode(0);
        $this->assertSame($contents, (string) file_get_contents($zone));

        $site->update(['custom_domain' => null]);

        $this->artisan('domains:sync-dns')->assertExitCode(0);

        $this->assertFileDoesNotExist($zone);
        $this->assertStringNotContainsString('acme.test', (string) file_get_contents($this->config));
    }

    public function test_it_does_nothing_without_dns_configuration(): void
    {
        config(['sites.dns.zones_path' => null, 'sites.dns.config_path' => null]);

        Site::factory()->for(User::factory())->create(['custom_domain' => 'acme.test']);

        $this->artisan('domains:sync-dns')->assertExitCode(0);

        $this->assertFileDoesNotExist($this->config);
    }
}
