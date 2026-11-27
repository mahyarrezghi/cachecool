<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Concerns\PostsTenantForms;
use Tests\TestCase;

class TenantRoutingTest extends TestCase
{
    use GrantsPaidPlan, PostsTenantForms, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Demo Site',
            'slug' => 'demo',
        ], $attributes));
    }

    public function test_sitemap_and_robots_only_list_published_pages(): void
    {
        $site = $this->makeSite(User::factory()->create());
        $site->pages()->where('path', '!=', '/')->update(['is_published' => false]);

        $base = 'http://demo.'.Site::baseDomain();

        $this->get($base.'/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.e($site->pathUrl('/')).'</loc>', false)
            ->assertDontSee('/about</loc>');

        $this->get($base.'/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /static/')
            ->assertSee('Sitemap: '.rtrim($site->primaryUrl(), '/').'/sitemap.xml');
    }

    public function test_domain_verification_token_is_served_on_the_custom_domain(): void
    {
        $site = $this->makeSite(User::factory()->create(), ['custom_domain' => 'acme.test']);
        $token = $site->verificationToken();

        $this->get('http://acme.test/.well-known/cachecool/'.$token)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee($token);

        $this->get('http://acme.test/.well-known/cachecool/wrong-token')->assertNotFound();
        $this->get('http://unknown.test/.well-known/cachecool/'.$token)->assertNotFound();
    }

    public function test_public_tenant_pages_do_not_start_a_session(): void
    {
        config(['session.driver' => 'database']);

        $this->makeSite(User::factory()->create());

        $response = $this->get('http://demo.'.Site::baseDomain().'/')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $response->assertCookieMissing(config('session.cookie'));
        $this->assertDatabaseCount('sessions', 0);
    }

    public function test_tenant_form_endpoint_still_starts_a_session(): void
    {
        config(['session.driver' => 'database']);
        Mail::fake();

        $this->makeSite(User::factory()->create());

        $response = $this->postTenantForm('http://demo.'.Site::baseDomain().'/_cc/forms', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'message' => 'Interested.',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact?sent=1');

        $response->assertCookie(config('session.cookie'));
        $this->assertDatabaseCount('sessions', 1);
    }
}
