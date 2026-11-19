<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\SiteContent;
use App\Services\Templates\HtmlDocument;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class TemplatePricingTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private const CALCULATOR_TEMPLATES = [
        'cleaning', 'moving', 'long-table', 'nimbus', 'plumber', 'vacation-rental',
    ];

    public function test_calculator_templates_expose_numeric_pricing_fields(): void
    {
        $repository = app(TemplateRepository::class);

        foreach (self::CALCULATOR_TEMPLATES as $slug) {
            $pricing = array_values(array_filter(
                $repository->schema($slug, 'index.html')['fields'],
                fn (array $field) => ($field['type'] ?? '') === 'price'
            ));

            $this->assertNotEmpty($pricing, "Template {$slug} exposes no pricing fields.");

            foreach ($pricing as $field) {
                $this->assertIsNumeric($field['default']);
                $this->assertArrayHasKey('price_key', $field);
                $this->assertArrayHasKey('min', $field);
                $this->assertArrayHasKey('max', $field);
            }
        }
    }

    public function test_saved_prices_are_rendered_into_the_calculator_config_and_labels(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages('cleaning')->create();
        $page = $site->pages()->where('path', '/')->firstOrFail();

        app(SiteContent::class)->save($page, [
            'price.hourly_rate' => 25,
            'price.extra_oven' => 40,
            'price.weekly_discount_percent' => 20,
        ]);

        $html = app(Renderer::class)->render($site->fresh(), $page->fresh());
        $dom = HtmlDocument::load($html);
        $body = HtmlDocument::body($dom);

        $this->assertNotNull($body);

        $pricing = json_decode($body->getAttribute('data-cc-pricing'), true);

        $this->assertEquals(25, $pricing['hourly_rate']);
        $this->assertEquals(40, $pricing['extra_oven']);
        $this->assertEquals(20, $pricing['weekly_discount_percent']);
        $this->assertStringContainsString('From <span data-cc-price-text="hourly_rate" data-cc-price-format="£{value}">£25</span> an hour', $html);
        $this->assertStringContainsString('Inside oven +£40', $html);
    }

    public function test_non_numeric_prices_are_ignored_and_ranges_are_clamped(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages('cleaning')->create();
        $page = $site->pages()->where('path', '/')->firstOrFail();

        app(SiteContent::class)->save($page, [
            'price.hourly_rate' => 'not a number',
            'price.extra_oven' => -5,
            'price.weekly_discount_percent' => 500,
        ]);

        $content = $page->fresh()->content;

        $this->assertArrayNotHasKey('price.hourly_rate', $content);
        $this->assertEquals(0, $content['price.extra_oven']);
        $this->assertEquals(100, $content['price.weekly_discount_percent']);
    }

    public function test_editor_renders_editable_price_fields(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages('cleaning')->create();
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $this->actingAs($user)
            ->get(route('sites.editor', [$site, $page]))
            ->assertOk()
            ->assertSee('Calculator prices')
            ->assertSee('Hourly rate (£)')
            ->assertSee('type="number"', false)
            ->assertSee('setPrice');
    }

    public function test_template_preview_includes_default_pricing(): void
    {
        $html = app(Renderer::class)->renderTemplatePreview('long-table', 'index.html');
        $body = HtmlDocument::body(HtmlDocument::load($html));

        $pricing = json_decode($body->getAttribute('data-cc-pricing'), true);

        $this->assertEquals(28, $pricing['package_canape']);
        $this->assertEquals(25, $pricing['guests_per_staff']);
    }
}
