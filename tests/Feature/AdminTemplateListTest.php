<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTemplateListTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_template_index_paginates_templates(): void
    {
        $total = count(app(TemplateRepository::class)->all());

        $this->assertGreaterThan(12, $total);

        $this->actingAs($this->admin())
            ->get(route('admin.templates.index'))
            ->assertOk()
            ->assertViewHas('view', 'grid')
            ->assertViewHas('templates', fn ($templates) => $templates->perPage() === 12 && $templates->total() === $total)
            ->assertSee('page=2', false);
    }

    public function test_templates_can_be_searched(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.templates.index', ['q' => 'northwind']))
            ->assertOk()
            ->assertSee('Northwind Consulting')
            ->assertViewHas('templates', fn ($templates) => $templates->pluck('slug')->all() === ['northwind']
                && $templates->total() === 1);
    }

    public function test_templates_can_be_filtered_by_status(): void
    {
        $admin = $this->admin();
        app(TemplateRepository::class)->setEnabled('northwind', false);

        $this->actingAs($admin)
            ->get(route('admin.templates.index', ['status' => 'disabled']))
            ->assertOk()
            ->assertSee('Northwind Consulting')
            ->assertViewHas('templates', fn ($templates) => $templates->pluck('slug')->all() === ['northwind']);

        $this->actingAs($admin)
            ->get(route('admin.templates.index', ['status' => 'enabled', 'q' => 'nimbus']))
            ->assertOk()
            ->assertSee('Nimbus Cloud')
            ->assertViewHas('templates', fn ($templates) => ! $templates->pluck('slug')->contains('northwind'));
    }

    public function test_templates_can_be_filtered_by_category(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.templates.index', ['category' => 'SaaS & Apps']))
            ->assertOk()
            ->assertSee('Nimbus Cloud')
            ->assertViewHas('templates', fn ($templates) => $templates->total() > 0
                && $templates->getCollection()->every(fn (array $template) => $template['category'] === 'SaaS & Apps'));
    }

    public function test_template_index_supports_list_and_grid_views(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.templates.index', ['view' => 'list']))
            ->assertOk()
            ->assertViewHas('view', 'list')
            ->assertSee('Actions');

        $this->actingAs($admin)
            ->get(route('admin.templates.index', ['view' => 'grid']))
            ->assertOk()
            ->assertViewHas('view', 'grid');
    }

    public function test_pagination_links_keep_the_active_filters_and_view(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.templates.index', ['q' => 'a', 'view' => 'list']))
            ->assertOk()
            ->assertSee('q=a', false)
            ->assertSee('view=list', false)
            ->assertSee('page=2', false)
            ->assertViewHas('templates', fn ($templates) => str_contains($templates->url(2), '/admin/templates'));
    }
}
