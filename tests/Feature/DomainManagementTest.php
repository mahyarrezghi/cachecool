<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\CertificateProbe;
use App\Services\Sites\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create([
            'name' => 'Domain Site',
            'slug' => 'domain-site',
            'custom_domain' => 'acme.test',
            'domain_verified_at' => now(),
            'domain_status' => 'awaiting_tls',
        ]);
    }

    public function test_admin_can_retry_dns_verification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->makeSite(User::factory()->create());
        $site->forceFill(['domain_status' => 'pending_dns', 'domain_verified_at' => null])->save();

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->txt['_cachecool.acme.test'] = [$site->verificationToken()];
        $this->app->instance(DnsResolver::class, $dns);
        config(['sites.server_ip' => '203.0.113.10']);

        $this->actingAs($admin)
            ->post(route('admin.domains.retry', $site))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('awaiting_tls', $site->fresh()->domain_status);
        $this->assertNotNull($site->fresh()->domain_verified_at);
        $this->assertSame('txt', $site->fresh()->domain_verification_mode);
    }

    public function test_domain_verifies_with_nameservers_only(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);

        $site = Site::factory()->for($user)->withPages()->create([
            'name' => 'Nameserver Site',
            'slug' => 'nameserver-site',
            'custom_domain' => 'acme.test',
            'domain_status' => 'pending_dns',
        ]);

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->ns['acme.test'] = ['ns1.cache.cool', 'ns2.cache.cool'];
        $this->app->instance(DnsResolver::class, $dns);
        config([
            'sites.server_ip' => '203.0.113.10',
            'sites.nameservers' => ['ns1.cache.cool', 'ns2.cache.cool'],
        ]);

        $this->actingAs($user)
            ->post(route('sites.domain.verify', $site))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $site->refresh();

        $this->assertSame('awaiting_tls', $site->domain_status);
        $this->assertSame('ns', $site->domain_verification_mode);
        $this->assertNotNull($site->domain_verified_at);
    }

    public function test_admin_can_mark_alias_and_activate_a_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->makeSite(User::factory()->create());

        $this->actingAs($admin)->get(route('admin.domains.index'))->assertOk()->assertSee('acme.test');

        $this->actingAs($admin)
            ->post(route('admin.domains.alias', $site))
            ->assertRedirect();

        $this->assertSame('awaiting_tls', $site->fresh()->domain_status);
        $this->assertNotNull($site->fresh()->domain_provisioned_at);

        $this->actingAs($admin)
            ->post(route('admin.domains.activate', $site))
            ->assertRedirect();

        $this->assertSame('active', $site->fresh()->domain_status);
        $this->assertNotNull($site->fresh()->tls_provisioned_at);
    }

    public function test_tls_check_activates_a_verified_alias(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->makeSite(User::factory()->create());
        $site->forceFill(['domain_status' => 'awaiting_tls', 'domain_verified_at' => now()])->save();

        $probe = new class implements CertificateProbe
        {
            public function hasValidCertificate(string $domain): bool
            {
                return $domain === 'acme.test';
            }
        };

        $this->app->instance(CertificateProbe::class, $probe);

        $this->artisan('domains:check-tls')->assertExitCode(0);

        $this->assertSame('active', $site->fresh()->domain_status);
        $this->assertNotNull($site->fresh()->tls_provisioned_at);
    }

    public function test_admin_can_remove_a_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->makeSite(User::factory()->create());

        $this->actingAs($admin)
            ->post(route('admin.domains.remove', $site))
            ->assertRedirect();

        $this->assertNull($site->fresh()->custom_domain);
        $this->assertSame('none', $site->fresh()->domain_status);
        $this->assertNull($site->fresh()->domain_verified_at);
    }
}
