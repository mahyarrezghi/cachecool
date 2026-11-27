<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\DnsResolver;
use App\Services\Sites\SiteContent;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class StaticPageCacheTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Demo Site',
            'slug' => 'demo',
        ], $attributes));
    }

    private function cachePath(string $suffix = ''): string
    {
        return app(StaticPageCache::class)->basePath().($suffix === '' ? '' : '/'.ltrim($suffix, '/'));
    }

    private function host(): string
    {
        return 'demo.'.Site::baseDomain();
    }

    public function test_first_request_writes_a_static_file_and_later_requests_serve_it(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user);

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertSee('Northwind');

        $file = $this->cachePath($this->host().'/index.html');

        $this->assertFileExists($file);

        file_put_contents($file, '<!doctype html><html><body>FROM STATIC FILE</body></html>');

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertSee('FROM STATIC FILE');
    }

    public function test_static_cache_files_are_not_served_as_web_routes(): void
    {
        $this->makeSite(User::factory()->create());

        // Apache blocks direct /static requests so tenant HTML never runs on the
        // platform origin; the app must not serve that path either.
        $this->get('http://'.$this->host().'/static/'.$this->host().'/index.html')
            ->assertNotFound();
    }

    public function test_editing_a_page_invalidates_its_static_files(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->get('http://'.$this->host().'/')->assertOk();

        $file = $this->cachePath($this->host().'/index.html');
        $this->assertFileExists($file);

        $page = $site->pages()->where('path', '/')->firstOrFail();
        $field = collect(app(TemplateRepository::class)->schema('northwind', 'index.html')['fields'])
            ->first(fn ($field) => $field['type'] === 'text' && str_contains($field['default'], 'Clear thinking'));

        $page->update(['content' => [$field['key'] => 'Edited headline']]);

        $this->assertFileDoesNotExist($file);

        $this->get('http://'.$this->host().'/')->assertSee('Edited headline');
        $this->assertFileExists($file);
    }

    public function test_editing_one_page_leaves_other_cached_pages_in_place(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->get('http://'.$this->host().'/')->assertOk();
        $this->get('http://'.$this->host().'/about')->assertOk();

        $this->assertFileExists($this->cachePath($this->host().'/index.html'));
        $this->assertFileExists($this->cachePath($this->host().'/about.html'));

        $site->pages()->where('path', '/')->firstOrFail()->update(['title' => 'New home title']);

        $this->assertFileDoesNotExist($this->cachePath($this->host().'/index.html'));
        $this->assertFileExists($this->cachePath($this->host().'/about.html'));
    }

    public function test_applying_content_to_all_pages_invalidates_the_site_once(): void
    {
        $site = $this->makeSite(User::factory()->create());
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $spy = $this->spy(StaticPageCache::class);

        app(SiteContent::class)->save($page, ['primary-nav' => []], true);

        $spy->shouldHaveReceived('forgetForSiteId')->once();
        $spy->shouldNotHaveReceived('forgetPage');
    }

    public function test_publishing_pages_invalidates_the_site_once(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();

        $spy = $this->spy(StaticPageCache::class);

        $this->actingAs($user)->patch(route('sites.pages.publish', $site), [
            '_cc_visibility' => 1,
            'published_pages' => [$home->id],
        ])->assertRedirect();

        $spy->shouldHaveReceived('forgetForSiteId')->once();
        $spy->shouldNotHaveReceived('forgetPage');
        $spy->shouldNotHaveReceived('forgetForSiteChange');
    }

    public function test_renaming_a_site_removes_the_old_host_directory(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->get('http://'.$this->host().'/')->assertOk();
        $this->assertDirectoryExists($this->cachePath($this->host()));

        $site->update(['slug' => 'renamed']);

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));

        $this->get('http://renamed.'.Site::baseDomain().'/')->assertOk();
        $this->assertFileExists($this->cachePath('renamed.'.Site::baseDomain().'/index.html'));
    }

    public function test_verified_custom_domain_is_cached_on_apex_and_www(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $site->forceFill([
            'custom_domain' => 'acme.test',
            'domain_verified_at' => now(),
        ])->save();

        $this->get('http://acme.test/')->assertOk();
        $this->get('http://www.acme.test/')->assertOk();

        $this->assertFileExists($this->cachePath('acme.test/index.html'));
        $this->assertFileExists($this->cachePath('www.acme.test/index.html'));
    }

    public function test_unverified_custom_domain_is_not_cached(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $site->update(['custom_domain' => 'acme.test']);

        $this->get('http://acme.test/')->assertStatus(503);

        $this->assertDirectoryDoesNotExist($this->cachePath('acme.test'));
    }

    public function test_form_success_requests_bypass_the_static_cache(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->get('http://'.$this->host().'/contact')->assertOk();

        $file = $this->cachePath($this->host().'/contact.html');
        file_put_contents($file, '<!doctype html><html><body>CACHED CONTACT</body></html>');

        $this->get('http://'.$this->host().'/contact?sent=1')
            ->assertOk()
            ->assertSee('Thanks!')
            ->assertDontSee('CACHED CONTACT');

        $this->assertStringContainsString('CACHED CONTACT', (string) file_get_contents($file));
    }

    public function test_unpublished_pages_are_not_cached(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $services = $site->pages()->where('path', '/services')->firstOrFail();

        $this->get('http://'.$this->host().'/services')->assertOk();
        $this->assertFileExists($this->cachePath($this->host().'/services.html'));

        $services->update(['is_published' => false]);

        $this->get('http://'.$this->host().'/services')->assertNotFound();
        $this->assertFileDoesNotExist($this->cachePath($this->host().'/services.html'));
    }

    public function test_warm_and_clear_commands(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->artisan('sites:static-cache', ['site' => $site->slug])->assertSuccessful();

        $this->assertFileExists($this->cachePath($this->host().'/index.html'));

        $this->artisan('sites:static-cache', ['site' => $site->slug, '--clear' => true])->assertSuccessful();

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_static_cache_command_handles_unknown_sites_clearing_everything_and_disabled_cache(): void
    {
        $this->artisan('sites:static-cache', ['site' => 'does-not-exist'])->assertFailed();

        $site = $this->makeSite(User::factory()->create());
        $cacheDir = $this->cachePath($this->host());

        $this->artisan('sites:static-cache', ['site' => $site->slug])->assertSuccessful();
        $this->assertDirectoryExists($cacheDir);

        $this->artisan('sites:static-cache', ['--clear' => true])->assertSuccessful();
        $this->assertDirectoryDoesNotExist($cacheDir);

        config(['sites.static_cache.enabled' => false]);

        $this->artisan('sites:static-cache')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($cacheDir);
    }

    public function test_disabled_cache_serves_dynamically_without_writing_files(): void
    {
        config(['sites.static_cache.enabled' => false]);

        $user = User::factory()->create();
        $this->makeSite($user);

        $this->get('http://'.$this->host().'/')->assertOk()->assertSee('Northwind');

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_refreshing_templates_clears_the_static_cache(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->makeSite($admin);

        $this->get('http://'.$this->host().'/')->assertOk();
        $this->assertFileExists($this->cachePath($this->host().'/index.html'));

        $this->actingAs($admin)
            ->post(route('admin.templates.refresh'))
            ->assertRedirect();

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_changing_branding_clears_all_static_caches(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->makeSite($admin);

        $this->get('http://'.$this->host().'/')->assertOk();
        $this->assertFileExists($this->cachePath($this->host().'/index.html'));

        $this->actingAs($admin)
            ->patch(route('admin.settings.branding.update'), ['app_name' => 'Acme Sites'])
            ->assertRedirect();

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_admin_can_clear_all_static_caches(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->makeSite($admin);

        $this->get('http://'.$this->host().'/')->assertOk();
        $this->assertFileExists($this->cachePath($this->host().'/index.html'));

        $this->actingAs($admin)
            ->post(route('admin.settings.cache.clear'))
            ->assertRedirect();

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_unverified_custom_domain_is_neither_served_nor_warmed(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->update(['custom_domain' => 'acme.test']);
        $site->forceFill(['domain_verified_at' => null])->save();

        $this->get('http://acme.test/')->assertStatus(503);
        $this->get('http://acme.test/sitemap.xml')->assertStatus(503);
        $this->get('http://acme.test/robots.txt')->assertStatus(503);

        app(StaticPageCache::class)->warm($site->refresh(), app(Renderer::class));

        $this->assertDirectoryDoesNotExist($this->cachePath('acme.test'));
    }

    public function test_custom_domain_verification_warms_the_custom_host(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->update(['custom_domain' => 'acme.test', 'contact_email' => null]);

        $site->forceFill(['domain_verified_at' => null])->save();

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->txt['_cachecool.acme.test'] = [$site->verificationToken()];
        $this->app->instance(DnsResolver::class, $dns);
        config(['sites.server_ip' => '203.0.113.10']);

        $this->actingAs($user)->post(route('sites.domain.verify', $site))->assertRedirect();

        $this->get('http://acme.test/')->assertOk();
        $this->assertFileExists($this->cachePath('acme.test/index.html'));
    }
}
