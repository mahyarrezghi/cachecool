<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\SiteContent;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteListEditingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sites.templates_path' => base_path('tests/Fixtures/templates')]);
        app()->forgetInstance(TemplateRepository::class);
    }

    private function makeSite(User $user): Site
    {
        return Site::factory()->for($user)->withPages('repeater')->create([
            'name' => 'Repeater Demo',
            'slug' => 'repeater-demo',
            'contact_email' => 'owner@example.com',
            'contact_email_verified_at' => now(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function list(array $fields, string $name): array
    {
        foreach ($fields as $field) {
            if (($field['type'] ?? '') === 'list' && $field['name'] === $name) {
                return $field;
            }
        }

        $this->fail("List {$name} not found.");
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function field(array $fields, string $type, ?string $tag = null): array
    {
        foreach ($fields as $field) {
            if (($field['type'] ?? '') === $type && ($tag === null || ($field['tag'] ?? '') === $tag)) {
                return $field;
            }
        }

        $this->fail("Field {$type} not found.");
    }

    public function test_list_schema_supports_variants_nesting_and_tables(): void
    {
        $schema = app(TemplateRepository::class)->schema('repeater', 'index.html');
        $cards = $this->list($schema['fields'], 'cards');
        $menus = $this->list($schema['fields'], 'menus');
        $rows = $this->list($schema['fields'], 'rows');

        $this->assertCount(2, $cards['variants']);
        $this->assertSame('featured', $cards['variants'][1]['id']);
        $this->assertSame('Featured', $cards['variants'][1]['label']);

        $menuVariant = $menus['variants'][0];
        $nested = $this->list($menuVariant['fields'], 'dishes');

        $this->assertSame('list', $nested['type']);
        $this->assertNotEmpty($nested['default_items']);
        $this->assertSame('tr', $rows['variants'][0]['tag']);
    }

    public function test_list_container_keeps_non_item_siblings_editable(): void
    {
        $schema = app(TemplateRepository::class)->schema('repeater', 'index.html');
        $heading = collect($schema['fields'])->first(
            fn ($field) => $field['type'] === 'text' && $field['default'] === 'Card heading'
        );

        $this->assertNotNull($heading);
        $this->assertCount(1, collect($schema['fields'])->filter(fn ($field) => $field['type'] === 'list' && $field['name'] === 'cards'));
    }

    public function test_saved_list_renders_variants_nested_items_and_table_rows(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $page = $site->pages()->where('path', '/')->firstOrFail();
        $schema = app(TemplateRepository::class)->schema('repeater', 'index.html');

        $cards = $this->list($schema['fields'], 'cards');
        $menus = $this->list($schema['fields'], 'menus');
        $rows = $this->list($schema['fields'], 'rows');

        $cardTitle = $this->field($cards['variants'][0]['fields'], 'text', 'h3');
        $cardBody = $this->field($cards['variants'][0]['fields'], 'text', 'p');
        $cardImage = $this->field($cards['variants'][0]['fields'], 'image', 'img');

        $menuTitle = $this->field($menus['variants'][0]['fields'], 'text', 'h3');
        $dishes = $this->list($menus['variants'][0]['fields'], 'dishes');
        $dishText = $this->field($dishes['variants'][0]['fields'], 'text', 'span');

        $rowCells = array_values(array_filter($rows['variants'][0]['fields'], fn ($field) => $field['type'] === 'text'));

        $page->content = [
            $cards['key'] => [
                [
                    '_variant' => $cards['variants'][0]['id'],
                    $cardTitle['key'] => 'First edited',
                    $cardBody['key'] => 'Body one',
                    $cardImage['key'] => ['src' => 'assets/img/a.svg', 'alt' => 'A edited'],
                ],
                [
                    '_variant' => $cards['variants'][1]['id'],
                    $cardTitle['key'] => 'Featured edited',
                    $cardBody['key'] => 'Body two',
                    $cardImage['key'] => ['src' => 'assets/img/b.svg', 'alt' => 'B edited'],
                ],
            ],
            $menus['key'] => [
                [
                    '_variant' => $menus['variants'][0]['id'],
                    $menuTitle['key'] => 'Dinner',
                    $dishes['key'] => [
                        ['_variant' => $dishes['variants'][0]['id'], $dishText['key'] => 'Soup'],
                        ['_variant' => $dishes['variants'][0]['id'], $dishText['key'] => 'Bread'],
                    ],
                ],
            ],
            $rows['key'] => [
                ['_variant' => $rows['variants'][0]['id'], $rowCells[0]['key'] => 'Small', $rowCells[1]['key'] => '£12'],
                ['_variant' => $rows['variants'][0]['id'], $rowCells[0]['key'] => 'Large', $rowCells[1]['key'] => '£24'],
            ],
        ];
        $page->save();

        $html = app(Renderer::class)->render($site->fresh(), $page->fresh());

        $this->assertStringContainsString('First edited', $html);
        $this->assertStringContainsString('Featured edited', $html);
        $this->assertMatchesRegularExpression('/class="card hot"/', $html);
        $this->assertStringContainsString('Dinner', $html);
        $this->assertStringContainsString('Bread', $html);
        $this->assertStringContainsString('£12', $html);
        $this->assertStringContainsString('£24', $html);
    }

    public function test_shared_nav_reorder_updates_other_pages_and_active_link(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();
        $about = $site->pages()->where('path', '/about')->firstOrFail();
        $nav = $this->list(app(TemplateRepository::class)->schema('repeater', 'index.html')['fields'], 'primary-nav');

        $link = $this->field($nav['variants'][0]['fields'], 'link', 'a');
        $text = $this->field($nav['variants'][0]['fields'], 'text', 'a');

        $values = [
            $nav['key'] => [
                ['_variant' => $nav['variants'][0]['id'], $link['key'] => 'about.html', $text['key'] => 'About'],
                ['_variant' => $nav['variants'][0]['id'], $link['key'] => 'index.html', $text['key'] => 'Home'],
            ],
        ];

        app(SiteContent::class)->save($home, $values, true);

        $this->assertSame($values[$nav['key']], $about->fresh()->content[$nav['key']]);

        $html = app(Renderer::class)->render($site->fresh(), $about->fresh());

        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/<a[^>]+href="\/about"[^>]*aria-current="page"/', $html);
        $this->assertMatchesRegularExpression('/<a[^>]+href="\/"[^>]*>Home<\/a>/', $html);
    }

    public function test_saving_lists_caps_items_sanitizes_links_and_prunes_unknown_keys(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();
        $nav = $this->list(app(TemplateRepository::class)->schema('repeater', 'index.html')['fields'], 'primary-nav');

        $link = $this->field($nav['variants'][0]['fields'], 'link', 'a');
        $text = $this->field($nav['variants'][0]['fields'], 'text', 'a');

        $items = [];

        for ($i = 0; $i < 60; $i++) {
            $items[] = [
                '_variant' => $nav['variants'][0]['id'],
                $link['key'] => 'javascript:alert(1)',
                $text['key'] => 'Item '.$i,
            ];
        }

        app(SiteContent::class)->save($home, ['dead-key' => 'old value', $nav['key'] => $items]);

        $content = $home->fresh()->content;

        $this->assertArrayNotHasKey('dead-key', $content);
        $this->assertCount(50, $content[$nav['key']]);
        $this->assertArrayNotHasKey($link['key'], $content[$nav['key']][0]);
    }

    public function test_preview_marks_list_items_and_templates_for_the_editor(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $html = app(Renderer::class)->render($site->fresh(), $page->fresh(), ['preview' => true]);

        $this->assertStringContainsString('data-cc-list-key="', $html);
        $this->assertStringContainsString('data-cc-list-item-key="', $html);
        $this->assertStringContainsString('data-cc-list-templates', $html);
        $this->assertStringContainsString('data-cc-active-class="active"', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
    }

    public function test_editor_renders_list_controls(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $this->actingAs($user)
            ->get(route('sites.editor', [$site, $page]))
            ->assertOk()
            ->assertSee('Add item')
            ->assertSee('Cards')
            ->assertSee('Featured');
    }

    public function test_real_template_editor_renders_shared_nav_list(): void
    {
        config(['sites.templates_path' => base_path('templates')]);
        app()->forgetInstance(TemplateRepository::class);

        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages('northwind')->create([
            'name' => 'Northwind Demo',
            'slug' => 'northwind-demo',
            'contact_email' => 'owner@example.com',
            'contact_email_verified_at' => now(),
        ]);
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $this->actingAs($user)
            ->get(route('sites.editor', [$site, $page]))
            ->assertOk()
            ->assertSee('Primary Nav')
            ->assertSee('Add item');
    }
}
