<?php

namespace Tests\Feature;

use App\Models\DomainClaim;
use App\Models\Site;
use App\Models\User;
use App\Services\Sites\CertificateProbe;
use App\Services\Sites\DnsResolver;
use App\Services\Sites\DomainClaims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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

    private function makeClaimableSite(User $user, string $slug): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create([
            'name' => 'Claim '.$slug,
            'slug' => $slug,
        ]);
    }

    private function saveDomain(User $user, Site $site, string $domain): TestResponse
    {
        return $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => $site->name,
            'slug' => $site->slug,
            'custom_domain' => $domain,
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

    public function test_owner_can_detach_a_custom_domain(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        app(DomainClaims::class)->claim($site, 'acme.test', DomainClaim::STATUS_VERIFIED);

        $this->actingAs($user)
            ->delete(route('sites.domain.destroy', $site))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $site->refresh();

        $this->assertNull($site->custom_domain);
        $this->assertSame('none', $site->domain_status);
        $this->assertNull($site->domain_verified_at);
        $this->assertDatabaseMissing('domain_claims', ['domain' => 'acme.test']);
    }

    public function test_detaching_keeps_a_purchased_domain_reserved(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        app(DomainClaims::class)->claim($site, 'acme.test', DomainClaim::STATUS_PURCHASED);

        $this->actingAs($user)
            ->delete(route('sites.domain.destroy', $site))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'acme.test',
            'site_id' => $site->id,
            'status' => DomainClaim::STATUS_PURCHASED,
        ]);
    }

    public function test_a_pending_claim_blocks_another_site(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $firstSite = $this->makeClaimableSite($first, 'first-site');
        $secondSite = $this->makeClaimableSite($second, 'second-site');

        $this->saveDomain($first, $firstSite, 'acme.test')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'acme.test',
            'site_id' => $firstSite->id,
            'status' => DomainClaim::STATUS_PENDING,
        ]);

        $this->saveDomain($second, $secondSite, 'acme.test')
            ->assertSessionHasErrors('custom_domain');

        $this->assertNull($secondSite->fresh()->custom_domain);
        $this->assertSame(
            $firstSite->id,
            DomainClaim::query()->where('domain', 'acme.test')->sole()->site_id
        );
    }

    public function test_a_verified_claim_still_blocks_another_site(): void
    {
        config(['sites.server_ip' => '203.0.113.10']);

        $first = User::factory()->create();
        $second = User::factory()->create();
        $firstSite = $this->makeClaimableSite($first, 'first-site');
        $secondSite = $this->makeClaimableSite($second, 'second-site');

        $this->saveDomain($first, $firstSite, 'acme.test')->assertSessionHasNoErrors();

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->txt['_cachecool.acme.test'] = [$firstSite->fresh()->verificationToken()];
        $this->app->instance(DnsResolver::class, $dns);

        $this->actingAs($first)
            ->post(route('sites.domain.verify', $firstSite))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            DomainClaim::STATUS_VERIFIED,
            DomainClaim::query()->where('domain', 'acme.test')->sole()->status
        );

        $this->saveDomain($second, $secondSite, 'acme.test')
            ->assertSessionHasErrors('custom_domain');

        $this->assertNull($secondSite->fresh()->custom_domain);
    }

    public function test_changing_the_domain_releases_the_previous_claim(): void
    {
        $user = User::factory()->create();
        $site = $this->makeClaimableSite($user, 'one-site');

        $this->saveDomain($user, $site, 'acme.test')->assertSessionHasNoErrors();
        $this->saveDomain($user, $site, 'brand.test')->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('domain_claims', ['domain' => 'acme.test']);
        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'brand.test',
            'site_id' => $site->id,
        ]);
    }

    public function test_an_expired_claim_can_be_taken_over(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $firstSite = $this->makeClaimableSite($first, 'first-site');
        $secondSite = $this->makeClaimableSite($second, 'second-site');

        $this->saveDomain($first, $firstSite, 'acme.test')->assertSessionHasNoErrors();

        DomainClaim::query()->where('domain', 'acme.test')->sole()
            ->forceFill(['expires_at' => now()->subMinute()])
            ->save();

        $this->saveDomain($second, $secondSite, 'acme.test')->assertSessionHasNoErrors();

        $this->assertSame('acme.test', $secondSite->fresh()->custom_domain);
        $this->assertSame($secondSite->id, DomainClaim::query()->where('domain', 'acme.test')->sole()->site_id);

        $firstSite->refresh();

        $this->assertNull($firstSite->custom_domain);
        $this->assertSame('none', $firstSite->domain_status);
    }
}
