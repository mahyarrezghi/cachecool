<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\StaticPageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class SeoDiscoveryTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Demo Site',
            'description' => 'A demo site.',
            'slug' => 'demo',
        ], $attributes));
    }

    private function host(): string
    {
        return 'demo.'.Site::baseDomain();
    }

    public function test_json_ld_is_rendered_by_default(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $home = $this->get('http://'.$this->host().'/')->assertOk();

        $home->assertSee('application/ld+json', false);
        $home->assertSee('"@type":"WebSite"', false);
        $home->assertSee('"@type":"Organization"', false);
        $home->assertSee('"@type":"WebPage"', false);
        $home->assertSee($site->primaryUrl(), false);

        $this->get('http://'.$this->host().'/about')
            ->assertOk()
            ->assertSee('"@type":"BreadcrumbList"', false);
    }

    public function test_json_ld_escapes_script_breaking_content(): void
    {
        $this->makeSite(User::factory()->create(), [
            'name' => 'Demo </script><script>alert(1)</script>',
            'description' => 'A & <B> site.',
        ]);

        $response = $this->get('http://'.$this->host().'/')->assertOk();

        $response->assertDontSee('</script><script>alert(1)</script>', false);
        $response->assertSee('\u003C/script\u003E', false);
    }

    public function test_json_ld_can_be_disabled(): void
    {
        $site = $this->makeSite(User::factory()->create(), [
            'settings' => ['seo' => ['json_ld' => false]],
        ]);

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertDontSee('application/ld+json', false);
    }

    public function test_llms_txt_lists_only_published_indexable_pages(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $site->pages()->where('path', '/about')->update(['seo' => ['noindex' => true]]);
        $site->pages()->where('path', '/services')->update(['is_published' => false]);

        $this->get('http://'.$this->host().'/llms.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# Demo Site', false)
            ->assertSee('> A demo site.', false)
            ->assertSee('## Pages', false)
            ->assertSee($site->pathUrl('/'), false)
            ->assertDontSee($site->pathUrl('/about'), false)
            ->assertDontSee($site->pathUrl('/services'), false);
    }

    public function test_llms_txt_can_be_disabled(): void
    {
        $site = $this->makeSite(User::factory()->create(), [
            'settings' => ['seo' => ['llms_txt' => false]],
        ]);

        $this->get('http://'.$this->host().'/llms.txt')->assertNotFound();
    }

    public function test_sitemap_excludes_noindex_pages_and_includes_lastmod(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $site->pages()->where('path', '/about')->update(['seo' => ['noindex' => true]]);

        $this->get('http://'.$this->host().'/sitemap.xml')
            ->assertOk()
            ->assertSee('<lastmod>', false)
            ->assertSee($site->pathUrl('/'), false)
            ->assertDontSee($site->pathUrl('/about'), false);
    }

    public function test_sitemap_index_control_switches_sitemap_xml_to_an_index(): void
    {
        $site = $this->makeSite(User::factory()->create(), [
            'settings' => ['seo' => ['sitemap_index' => true]],
        ]);

        $this->get('http://'.$this->host().'/sitemap.xml')
            ->assertOk()
            ->assertSee('<sitemapindex', false)
            ->assertSee(rtrim($site->primaryUrl(), '/').'/sitemap-pages.xml', false);

        $this->get('http://'.$this->host().'/sitemap-pages.xml')
            ->assertOk()
            ->assertSee('<urlset', false)
            ->assertSee($site->pathUrl('/'), false);
    }

    public function test_sitemap_can_be_disabled_and_is_removed_from_robots(): void
    {
        $site = $this->makeSite(User::factory()->create(), [
            'settings' => ['seo' => ['sitemap' => false]],
        ]);

        $this->get('http://'.$this->host().'/sitemap.xml')->assertNotFound();
        $this->get('http://'.$this->host().'/sitemap-pages.xml')->assertNotFound();

        $this->get('http://'.$this->host().'/robots.txt')
            ->assertOk()
            ->assertDontSee('Sitemap:');
    }

    public function test_owner_can_save_search_settings_and_the_static_cache_is_cleared(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->get('http://'.$this->host().'/')->assertOk();

        $cached = app(StaticPageCache::class)->filePath($this->host(), '/');
        $this->assertFileExists($cached);

        $this->actingAs($user)
            ->patch(route('sites.seo.update', $site), [
                'seo_json_ld' => '1',
                'seo_llms_txt' => '1',
                'seo_sitemap' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = $site->fresh()->settings['seo'];

        $this->assertTrue($settings['json_ld']);
        $this->assertTrue($settings['llms_txt']);
        $this->assertTrue($settings['sitemap']);
        $this->assertFalse($settings['sitemap_index']);
        $this->assertFileDoesNotExist($cached);
    }

    public function test_other_users_cannot_change_search_settings(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->patch(route('sites.seo.update', $site), ['seo_json_ld' => '1'])
            ->assertForbidden();
    }

    public function test_guests_cannot_change_search_settings(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->patch(route('sites.seo.update', $site), ['seo_json_ld' => '1'])
            ->assertRedirect(route('login'));
    }
}
