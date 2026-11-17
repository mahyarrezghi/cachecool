<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, string $template = 'northwind'): Site
    {
        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create([
            'name' => 'Client Site',
            'slug' => 'client-site',
            'template_slug' => $template,
        ]);

        foreach ($repository->pages($template) as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['name'] ?? $page['title'],
            ]);
        }

        return $site;
    }

    public function test_admin_can_disable_and_reenable_a_template(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.templates.toggle', ['template' => 'northwind']))
            ->assertRedirect();

        $this->assertTrue(app(TemplateRepository::class)->isDisabled('northwind'));

        $this->actingAs($admin)
            ->get(route('sites.create'))
            ->assertOk()
            ->assertDontSee('Northwind Consulting');

        $this->actingAs($admin)
            ->get(route('admin.templates.index'))
            ->assertOk()
            ->assertSee('Northwind Consulting')
            ->assertSee('Enable for new sites');

        $this->actingAs($admin)
            ->post(route('admin.templates.toggle', ['template' => 'northwind']))
            ->assertRedirect();

        $this->assertTrue(app(TemplateRepository::class)->isEnabled('northwind'));

        $this->actingAs($admin)
            ->get(route('sites.create'))
            ->assertOk()
            ->assertSee('Northwind Consulting');
    }

    public function test_disabled_template_cannot_be_used_for_new_sites(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        app(TemplateRepository::class)->setEnabled('northwind', false);

        $this->actingAs($client)
            ->from(route('sites.create'))
            ->post(route('sites.store'), [
                'template' => 'northwind',
                'name' => 'My Site',
                'slug' => 'my-site',
            ])
            ->assertSessionHasErrors('template');

        $this->assertDatabaseMissing('sites', ['slug' => 'my-site']);

        $this->actingAs($client)
            ->post(route('sites.store'), [
                'template' => 'bloom',
                'name' => 'My Site',
                'slug' => 'my-site',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('sites', ['slug' => 'my-site', 'template_slug' => 'bloom']);
    }

    public function test_existing_sites_keep_rendering_when_their_template_is_disabled(): void
    {
        config(['sites.static_cache.enabled' => false]);

        $client = User::factory()->create(['role' => 'client']);
        $site = $this->makeSite($client, 'northwind');

        app(TemplateRepository::class)->setEnabled('northwind', false);

        $this->get('http://'.$site->slug.'.'.Site::baseDomain().'/')
            ->assertOk()
            ->assertDontSee('Page unavailable');
    }

    public function test_clients_cannot_toggle_templates(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)
            ->post(route('admin.templates.toggle', ['template' => 'northwind']))
            ->assertForbidden();
    }

    public function test_the_last_enabled_template_cannot_be_disabled(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.templates.toggle', ['template' => 'northwind']))
            ->assertRedirect();

        $this->assertTrue(app(TemplateRepository::class)->isDisabled('northwind'));

        $this->actingAs($admin)
            ->post(route('admin.templates.toggle', ['template' => 'bloom']))
            ->assertRedirect();

        $repository = app(TemplateRepository::class);

        $this->assertTrue($repository->isEnabled('bloom'));
        $this->assertTrue($repository->isDisabled('northwind'));
    }
}
