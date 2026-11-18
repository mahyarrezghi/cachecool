<?php

namespace Tests\Feature;

use App\Models\User;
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
            ->assertSee('From £18 an hour.', false)
            ->assertDontSee('&pound;', false);
    }

    public function test_unknown_template_page_returns_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('templates.preview', ['template' => 'northwind', 'page' => '/nope']))
            ->assertNotFound();
    }
}
