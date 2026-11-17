<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\TemplateRepository;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCacheTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create(array_merge([
            'name' => 'Cache Demo',
            'slug' => 'cache-demo',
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

    private function host(string $slug = 'cache-demo'): string
    {
        return $slug.'.'.Site::baseDomain();
    }

    private function cachePath(string $suffix): string
    {
        return app(StaticPageCache::class)->basePath().'/'.ltrim($suffix, '/');
    }

    public function test_admins_can_view_the_cache_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->makeSite($admin);

        $this->get('http://'.$this->host().'/')->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Static cache')
            ->assertSee($site->name)
            ->assertSee('Cached files')
            ->assertSee('Cache per website')
            ->assertSee('Enabled');
    }

    public function test_clients_cannot_access_the_cache_dashboard(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($client)->post(route('admin.settings.cache.update'), ['max_age' => 60])->assertForbidden();
    }

    public function test_cache_settings_control_the_max_age_and_disable_clears_files(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->makeSite($admin);

        $this->get('http://'.$this->host().'/')->assertOk();
        $this->assertFileExists($this->cachePath($this->host().'/index.html'));

        $this->actingAs($admin)->post(route('admin.settings.cache.update'), [
            'enabled' => '1',
            'max_age' => '120',
        ])->assertRedirect();

        $this->assertSame('120', Settings::get('static_cache_max_age'));

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=120, public');

        $this->actingAs($admin)->post(route('admin.settings.cache.update'), [
            'max_age' => '120',
        ])->assertRedirect();

        $this->assertFalse(app(StaticPageCache::class)->enabled());
        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-cache, private');

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_admins_can_rebuild_and_clear_a_single_site_cache(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->makeSite($admin);

        $this->actingAs($admin)
            ->post(route('admin.settings.cache.sites.rebuild', $site))
            ->assertRedirect();

        $this->assertFileExists($this->cachePath($this->host().'/index.html'));

        $this->actingAs($admin)
            ->post(route('admin.settings.cache.sites.clear', $site))
            ->assertRedirect();

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
    }

    public function test_admins_can_rebuild_and_clear_every_cache(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->makeSite($admin);
        $this->makeSite($admin, ['name' => 'Second Site', 'slug' => 'second-site']);

        $this->actingAs($admin)->post(route('admin.settings.cache.rebuild'))->assertRedirect();

        $this->assertFileExists($this->cachePath($this->host().'/index.html'));
        $this->assertFileExists($this->cachePath($this->host('second-site').'/index.html'));

        $this->actingAs($admin)->post(route('admin.settings.cache.clear'))->assertRedirect();

        $this->assertDirectoryDoesNotExist($this->cachePath($this->host()));
        $this->assertDirectoryDoesNotExist($this->cachePath($this->host('second-site')));
    }

    public function test_max_age_is_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.settings.cache.update'), ['max_age' => '999999'])
            ->assertSessionHasErrors('max_age');
    }
}
