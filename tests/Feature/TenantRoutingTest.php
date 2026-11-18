<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class TenantRoutingTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create(array_merge([
            'name' => 'Demo Site',
            'slug' => 'demo',
            'template_slug' => 'northwind',
        ], $attributes));

        foreach ($repository->pages('northwind') as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['name'] ?? $page['title'],
            ]);
        }

        return $site;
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
}
