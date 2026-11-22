<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class AutoVerifyDomainsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_verifies_pending_domains_using_nameservers(): void
    {
        config([
            'sites.server_ip' => '203.0.113.10',
            'sites.nameservers' => ['ns1.cache.cool', 'ns2.cache.cool'],
        ]);

        $site = Site::factory()->for(User::factory())->create([
            'custom_domain' => 'acme.test',
            'domain_status' => 'pending_dns',
        ]);

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->ns['acme.test'] = ['ns1.cache.cool', 'ns2.cache.cool'];
        $this->app->instance(DnsResolver::class, $dns);

        $this->artisan('domains:auto-verify')->assertExitCode(0);

        $site->refresh();

        $this->assertSame('awaiting_tls', $site->domain_status);
        $this->assertSame('ns', $site->domain_verification_mode);
        $this->assertNotNull($site->domain_verified_at);
    }

    public function test_it_records_an_error_when_dns_does_not_match(): void
    {
        config(['sites.server_ip' => '203.0.113.10', 'sites.nameservers' => ['ns1.cache.cool']]);

        $site = Site::factory()->for(User::factory())->create([
            'custom_domain' => 'acme.test',
            'domain_status' => 'pending_dns',
        ]);

        $this->app->instance(DnsResolver::class, new FakeDnsResolver);

        $this->artisan('domains:auto-verify')->assertExitCode(0);

        $site->refresh();

        $this->assertSame('pending_dns', $site->domain_status);
        $this->assertNotNull($site->domain_error);
    }
}
