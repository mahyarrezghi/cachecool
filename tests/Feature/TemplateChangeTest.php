<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateChangeTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, string $template = 'northwind'): Site
    {
        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create([
            'name' => 'Client Site',
            'slug' => 'client-site',
            'template_slug' => $template,
            'settings' => ['favicon' => '/storage/sites/1/favicon.png'],
        ]);

        foreach ($repository->pages($template) as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['name'] ?? $page['title'],
            ]);
        }

        $site->pages()->where('path', '/')->update([
            'content' => ['headline' => 'Old custom headline'],
            'seo' => ['title' => 'Old SEO title'],
        ]);

        $site->submissions()->create([
            'page_path' => '/contact',
            'data' => ['name' => 'Jane Doe'],
        ]);

        return $site;
    }

    public function test_owner_can_change_template_and_pages_are_reset(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->from(route('sites.template.edit', $site))
            ->post(route('sites.template.update', $site), [
                'template' => 'bloom',
                '_cc_reset' => '1',
            ])
            ->assertRedirect(route('sites.show', $site));

        $site->refresh();

        $this->assertSame('bloom', $site->template_slug);
        $this->assertSame(
            collect(app(TemplateRepository::class)->pages('bloom'))->pluck('path')->sort()->values()->all(),
            $site->pages()->pluck('path')->sort()->values()->all()
        );

        $home = $site->pages()->where('path', '/')->firstOrFail();

        $this->assertNull($home->content['headline'] ?? null);
        $this->assertNull($home->seo['title'] ?? null);
        $this->assertSame(1, $site->submissions()->count());
        $this->assertSame('/storage/sites/1/favicon.png', $site->settings['favicon']);
    }

    public function test_template_change_requires_confirmation_and_a_different_enabled_template(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $pageCount = $site->pages()->count();

        $this->actingAs($user)
            ->from(route('sites.template.edit', $site))
            ->post(route('sites.template.update', $site), ['template' => 'bloom'])
            ->assertSessionHasErrors('_cc_reset');

        $this->actingAs($user)
            ->from(route('sites.template.edit', $site))
            ->post(route('sites.template.update', $site), ['template' => 'northwind', '_cc_reset' => '1'])
            ->assertSessionHasErrors('template');

        $this->actingAs($user)
            ->from(route('sites.template.edit', $site))
            ->post(route('sites.template.update', $site), ['template' => 'missing', '_cc_reset' => '1'])
            ->assertSessionHasErrors('template');

        app(TemplateRepository::class)->setEnabled('bloom', false);

        $this->actingAs($user)
            ->from(route('sites.template.edit', $site))
            ->post(route('sites.template.update', $site), ['template' => 'bloom', '_cc_reset' => '1'])
            ->assertSessionHasErrors('template');

        $this->assertSame('northwind', $site->fresh()->template_slug);
        $this->assertSame($pageCount, $site->pages()->count());
    }

    public function test_template_picker_lists_other_templates_but_not_the_current_one(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->get(route('sites.template.edit', $site))
            ->assertOk()
            ->assertSee('Bloom Studio')
            ->assertDontSee('Northwind Consulting');
    }

    public function test_other_users_cannot_change_the_template(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = $this->makeSite($owner);

        $this->actingAs($intruder)->get(route('sites.template.edit', $site))->assertForbidden();
        $this->actingAs($intruder)
            ->post(route('sites.template.update', $site), ['template' => 'bloom', '_cc_reset' => '1'])
            ->assertForbidden();

        $this->assertSame('northwind', $site->fresh()->template_slug);
    }
}
