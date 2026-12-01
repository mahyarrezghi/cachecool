<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\TemplateRepository;
use App\Support\Branding;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\PostsTenantForms;
use Tests\TestCase;

class MainSiteTest extends TestCase
{
    use PostsTenantForms, RefreshDatabase;

    private function setTemplate(User $admin, string $slug): Site
    {
        $this->actingAs($admin)
            ->patch(route('admin.settings.main-site.update'), ['template' => $slug])
            ->assertRedirect(route('admin.settings.edit').'#main-site');

        $site = Site::query()->where('template_slug', $slug)->firstOrFail();
        $this->assertTrue($site->isMainSite());

        return $site;
    }

    private function cachePath(Site $site, string $suffix = ''): string
    {
        $host = $site->slug.'.'.Site::baseDomain();

        return app(StaticPageCache::class)->basePath().'/'.$host.($suffix === '' ? '' : '/'.ltrim($suffix, '/'));
    }

    public function test_guest_home_still_redirects_when_no_main_site_is_enabled(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_admin_can_use_a_template_for_the_main_site(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'relay');

        $this->get('/')->assertOk()->assertSee('Project management your team will');
        $this->get('/admin/settings')->assertOk()->assertSee('Relay')->assertSee('Edit content');

        $this->assertSame('1', Settings::get('main_site_enabled'));
        $this->assertSame($site->id, (int) Settings::get('main_site_id'));
    }

    public function test_main_site_uses_the_app_name_as_the_page_title(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->setTemplate($admin, 'relay');

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>'.Branding::name().'</title>', false)
            ->assertDontSee('Relay — SaaS product', false);
    }

    public function test_main_site_serves_multiple_template_pages_at_the_root(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->setTemplate($admin, 'northwind');

        $this->get('/about')->assertOk()->assertSee('Built for the messy middle.');
    }

    public function test_existing_app_routes_take_precedence_over_main_site_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'northwind');

        $site->pages()->create([
            'path' => '/pricing',
            'template_file' => 'index.html',
            'title' => 'Main site pricing',
            'is_published' => true,
        ]);

        $this->get('/pricing')->assertOk()->assertSee('Start free. Upgrade when you need your own domain.');
        $this->assertFileDoesNotExist($this->cachePath($site, 'pricing.html'));
    }

    public function test_main_site_root_is_cached_and_served_from_the_static_cache(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'relay');

        $response = $this->get('/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age='.app(StaticPageCache::class)->maxAge().', public');

        $file = $this->cachePath($site, 'index.html');
        $this->assertFileExists($file);
        $this->withHeaders(['If-None-Match' => (string) $response->headers->get('ETag')])
            ->get('/')
            ->assertStatus(304);

        file_put_contents($file, '<!doctype html><html><body>FROM STATIC FILE</body></html>');

        $this->get('/')->assertOk()->assertSee('FROM STATIC FILE');
    }

    public function test_main_site_subpages_are_cached(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'northwind');

        $this->get('/about')->assertOk()->assertSee('Built for the messy middle.');

        $file = $this->cachePath($site, 'about.html');
        $this->assertFileExists($file);

        file_put_contents($file, '<!doctype html><html><body>FROM STATIC FILE</body></html>');

        $this->get('/about')->assertOk()->assertSee('FROM STATIC FILE');
    }

    public function test_main_site_content_can_be_edited_in_the_site_editor(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'relay');
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $field = collect(app(TemplateRepository::class)->schema('relay', 'index.html')['fields'])
            ->firstWhere('type', 'text');

        $this->get('/')->assertOk();

        $file = $this->cachePath($site, 'index.html');
        $this->assertFileExists($file);

        $this->putJson(route('sites.pages.save', [$site, $page]), [
            'values' => [$field['key'] => 'Fresh main site headline'],
        ])->assertOk();

        $this->assertFileDoesNotExist($file);
        $this->get('/')->assertOk()->assertSee('Fresh main site headline');
        $this->assertFileExists($file);
    }

    public function test_changing_the_main_site_template_requires_confirmation_and_resets_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'relay');

        $this->actingAs($admin)
            ->from(route('admin.settings.edit').'#main-site')
            ->patch(route('admin.settings.main-site.update'), ['template' => 'bloom'])
            ->assertSessionHasErrors('_cc_reset');

        $this->assertSame('relay', $site->fresh()->template_slug);

        $this->actingAs($admin)
            ->patch(route('admin.settings.main-site.update'), [
                'template' => 'bloom',
                '_cc_reset' => '1',
            ])
            ->assertRedirect(route('admin.settings.edit').'#main-site');

        $site->refresh();

        $this->assertSame('bloom', $site->template_slug);
        $this->assertSame(
            collect(app(TemplateRepository::class)->pages('bloom'))->pluck('path')->sort()->values()->all(),
            $site->pages()->pluck('path')->sort()->values()->all()
        );
    }

    public function test_main_site_can_be_disabled_without_deleting_its_content(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'relay');

        $this->get('/')->assertOk();
        $this->assertFileExists($this->cachePath($site, 'index.html'));

        $this->actingAs($admin)
            ->patch(route('admin.settings.main-site.update'), ['template' => ''])
            ->assertRedirect(route('admin.settings.edit').'#main-site');

        $this->assertDirectoryDoesNotExist($this->cachePath($site));
        $this->assertSame('0', Settings::get('main_site_enabled'));
        $this->assertSame($site->id, (int) Settings::get('main_site_id'));
        $this->assertSame(1, $site->pages()->count());

        $this->actingAs($admin)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_clients_cannot_change_the_main_site(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)
            ->patch(route('admin.settings.main-site.update'), ['template' => 'relay'])
            ->assertForbidden();

        $this->assertNull(Settings::get('main_site_id'));
    }

    public function test_main_site_form_submissions_are_stored(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'bastion');

        $this->postTenantForm('/_cc/forms', [
            '_cc_page' => '/',
            '_cc_hp' => '',
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'message' => 'Hello from the main site.',
        ])->assertRedirect('/?sent=1');

        $this->assertDatabaseHas('form_submissions', [
            'site_id' => $site->id,
            'page_path' => '/',
        ]);
    }

    public function test_main_site_editor_links_to_the_app_root(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->setTemplate($admin, 'relay');
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $response = $this->actingAs($admin)->get(route('sites.editor', [$site, $page]))->assertOk();

        $response->assertSee('href="'.Site::urlFor(Site::appHost()).'"', false);
        $response->assertDontSee($site->subdomainUrl(), false);
    }

    public function test_main_site_settings_render_on_the_admin_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Main site');
    }
}
