<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, ?string $description = null): Site
    {
        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create([
            'name' => 'Client Site',
            'description' => $description,
            'slug' => 'client-site',
            'template_slug' => 'northwind',
        ]);

        foreach ($repository->pages('northwind') as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['name'] ?? $page['title'],
            ]);
        }

        return $site;
    }

    public function test_description_can_be_set_when_creating_a_site(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('sites.store'), [
            'template' => 'northwind',
            'name' => 'Client Site',
            'description' => 'Strategy and design for growing teams.',
            'slug' => 'client-site',
            'contact_email' => '',
        ])->assertRedirect();

        $this->assertSame(
            'Strategy and design for growing teams.',
            Site::query()->where('slug', 'client-site')->firstOrFail()->description
        );
    }

    public function test_description_is_appended_to_the_page_title(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, 'Strategy and design for growing teams.');
        $page = $site->pages()->where('path', '/')->firstOrFail();
        $page->update(['seo' => ['title' => 'Our services']]);

        $this->actingAs($user)
            ->get(route('sites.preview', [$site, $page]))
            ->assertOk()
            ->assertSee('<title>Our services — Strategy and design for growing teams.</title>', false)
            ->assertSee('<meta name="description" content="Strategy and design for growing teams.">', false);
    }

    public function test_home_title_uses_the_site_name_instead_of_the_template_tagline(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, 'Strategy and design for growing teams.');
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $this->actingAs($user)
            ->get(route('sites.preview', [$site, $page]))
            ->assertOk()
            ->assertSee('<title>Client Site — Strategy and design for growing teams.</title>', false)
            ->assertDontSee('Northwind Consulting — Strategy for growing companies', false);
    }

    public function test_page_seo_description_overrides_the_site_description(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, 'Strategy and design for growing teams.');
        $page = $site->pages()->where('path', '/')->firstOrFail();
        $page->update([
            'seo' => [
                'title' => 'Our services',
                'description' => 'A page-specific meta description.',
            ],
        ]);

        $this->actingAs($user)
            ->get(route('sites.preview', [$site, $page]))
            ->assertOk()
            ->assertSee('<meta name="description" content="A page-specific meta description.">', false)
            ->assertDontSee('<meta name="description" content="Strategy and design for growing teams.">', false);
    }

    public function test_description_can_be_changed_and_removed_from_site_settings(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $page = $site->pages()->where('path', '/')->firstOrFail();
        $page->update(['seo' => ['title' => 'Our services']]);

        $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => 'Client Site',
            'description' => 'Strategy and design for growing teams.',
            'slug' => 'client-site',
            'contact_email' => '',
        ])->assertRedirect();

        $this->assertSame('Strategy and design for growing teams.', $site->fresh()->description);

        $this->actingAs($user)
            ->get(route('sites.preview', [$site, $page]))
            ->assertSee('<title>Our services — Strategy and design for growing teams.</title>', false);

        $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => 'Client Site',
            'description' => '',
            'slug' => 'client-site',
            'contact_email' => '',
        ])->assertRedirect();

        $this->assertNull($site->fresh()->description);

        $this->actingAs($user)
            ->get(route('sites.preview', [$site, $page]))
            ->assertSee('<title>Our services</title>', false);
    }

    public function test_main_site_description_is_appended_to_the_branded_title(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.main-site.update'), ['template' => 'relay'])
            ->assertRedirect();

        $site = Site::query()->where('template_slug', 'relay')->firstOrFail();

        $this->actingAs($admin)->patch(route('sites.update', $site), [
            'name' => $site->name,
            'description' => 'Build your website without code.',
            'slug' => $site->slug,
            'contact_email' => '',
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>'.Branding::name().' — Build your website without code.</title>', false);
    }
}
