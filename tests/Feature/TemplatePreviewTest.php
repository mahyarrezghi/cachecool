<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplatePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_pages_can_be_previewed_by_path(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'northwind', 'page' => '/about']))
            ->assertOk()
            ->assertSee('Built for the messy middle.');
    }

    public function test_template_preview_links_point_back_into_preview_mode(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'northwind', 'file' => 'index.html']))
            ->assertOk()
            ->assertSee('page=%2Fabout', false)
            ->assertSee('page=%2Fservices', false);
    }

    public function test_non_ascii_currency_symbol_is_not_entity_encoded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'cleaning', 'page' => '/']))
            ->assertOk()
            ->assertSee('£18', false)
            ->assertSee('an hour.', false)
            ->assertDontSee('&pound;', false);
    }

    public function test_template_footer_credits_the_app_and_links_to_the_main_site(): void
    {
        Settings::set('app_name', 'Acme Sites');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'cleaning', 'page' => '/']))
            ->assertOk()
            ->assertSee('Powered by <a href="'.Site::urlFor(Site::appHost()).'/" data-cc-app-credit><span data-cc-app-name>Acme Sites</span></a>', false)
            ->assertDontSee('Unsplash');
    }

    public function test_script_markup_survives_the_template_preview_renderer(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'vacation-rental', 'file' => 'index.html']))
            ->assertOk()
            ->assertSee('class="dn">${d}</span>', false)
            ->assertSee('data-d="${d}"', false)
            ->assertSee('</button>`}', false);
    }

    public function test_unknown_template_page_returns_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'northwind', 'page' => '/nope']))
            ->assertNotFound();
    }
}
