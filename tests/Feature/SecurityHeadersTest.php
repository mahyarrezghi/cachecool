<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_responses_have_security_headers(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
        $response->assertHeaderMissing('Strict-Transport-Security');

        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString('script-src', $csp);
        $this->assertStringNotContainsString('style-src', $csp);
    }

    public function test_preview_responses_allow_same_origin_framing(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages()->create();
        $page = $site->pages()->firstOrFail();

        $preview = $this->actingAs($user)->get(route('sites.preview', [$site, $page]))->assertOk();

        $preview->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", $preview->headers->get('Content-Security-Policy'));

        $template = $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'northwind', 'file' => 'index.html']))
            ->assertOk();

        $template->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", $template->headers->get('Content-Security-Policy'));
    }

    public function test_tenant_responses_allow_same_origin_framing(): void
    {
        $site = Site::factory()->for(User::factory())->withPages()->create([
            'slug' => 'headers-site',
        ]);

        $response = $this->get('http://'.$site->slug.'.'.Site::baseDomain().'/')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
    }
}
