<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SiteCopyGeneration;
use App\Models\User;
use App\Services\Sites\CopyGenerator;
use App\Services\Sites\SiteBrief;
use App\Services\Sites\SiteContent;
use App\Services\Templates\TemplateRepository;
use App\Support\AiSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteCopyGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sites.templates_path' => base_path('tests/Fixtures/templates')]);
        app()->forgetInstance(TemplateRepository::class);

        Settings::set(AiSettings::ENABLED, '1');
        Settings::set(AiSettings::BASE_URL, 'https://api.example.test/v1');
        Settings::set(AiSettings::MODEL, 'example-model');
        app(AiSettings::class)->storeApiKey('sk-secret-value');
    }

    private function makeSite(User $user): Site
    {
        $site = Site::factory()->for($user)->withPages('repeater')->create([
            'name' => 'Repeater Demo',
            'slug' => 'repeater-demo',
            'description' => null,
        ]);

        app(SiteBrief::class)->save($site, [
            'business_name' => 'Repeater Demo',
            'what_you_do' => 'We make things for other things.',
        ]);

        return $site->fresh();
    }

    /**
     * @return array{h2: string, cards: array<string, mixed>, h3: string, about_h1: string, about_p: string}
     */
    private function keys(Site $site): array
    {
        $content = app(SiteContent::class);
        $home = $site->pages()->where('path', '/')->firstOrFail();
        $about = $site->pages()->where('path', '/about')->firstOrFail();

        $homeFields = collect($content->fieldsFor($home));
        $aboutFields = collect($content->fieldsFor($about));

        $cards = $homeFields->first(fn (array $field) => ($field['type'] ?? '') === 'list' && ($field['name'] ?? '') === 'cards');

        return [
            'h2' => $homeFields->firstWhere('tag', 'h2')['key'],
            'cards' => $cards,
            'h3' => collect($cards['variants'][0]['fields'])->firstWhere('tag', 'h3')['key'],
            'about_h1' => $aboutFields->firstWhere('tag', 'h1')['key'],
            'about_p' => $aboutFields->firstWhere('tag', 'p')['key'],
        ];
    }

    /**
     * @param  array<string, mixed>  $keys
     * @return array<string, mixed>
     */
    private function payload(array $keys): array
    {
        $variant = $keys['cards']['variants'][0];
        $subfields = collect($variant['fields'])->where('tag', '!=', 'img')->keyBy('tag');

        return [
            'fields' => [
                $keys['h2'] => 'What we do',
                $keys['about_h1'] => 'About us',
                $keys['about_p'] => 'A short page about the fixture.',
            ],
            'lists' => [
                $keys['cards']['key'] => [[
                    '_variant' => $variant['id'],
                    $subfields->get('h3')['key'] => 'Alpha',
                    $subfields->get('p')['key'] => 'First thing',
                ]],
            ],
            'seo_title' => 'Repeater fixture home',
            'description' => 'A short fixture description.',
        ];
    }

    private function fakeAi(array $keys): void
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode($this->payload($keys))],
                ]],
            ]),
        ]);
    }

    public function test_generation_applies_copy_and_seo(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $keys = $this->keys($site);
        $this->fakeAi($keys);

        app(CopyGenerator::class)->queue($site, $user);

        $generation = $site->copyGenerations()->latest('id')->firstOrFail();
        $this->assertSame(SiteCopyGeneration::STATUS_APPLIED, $generation->status, (string) $generation->error);

        $home = $site->pages()->where('path', '/')->firstOrFail()->fresh();
        $about = $site->pages()->where('path', '/about')->firstOrFail()->fresh();

        $this->assertSame('What we do', $home->content[$keys['h2']]);
        $this->assertSame('Alpha', $home->content[$keys['cards']['key']][0][$keys['h3']]);
        $this->assertSame('About us', $about->content[$keys['about_h1']]);
        $this->assertSame('A short page about the fixture.', $about->content[$keys['about_p']]);

        $this->assertSame('Repeater fixture home', $home->seo['title']);
        $this->assertSame('A short fixture description.', $home->seo['description']);
        $this->assertSame('A short fixture description.', $site->fresh()->description);
    }

    public function test_safe_mode_keeps_hand_edited_fields(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $keys = $this->keys($site);
        $this->fakeAi($keys);

        $home = $site->pages()->where('path', '/')->firstOrFail();
        $home->content = [$keys['h2'] => 'Hand edited heading'];
        $home->saveQuietly();

        app(CopyGenerator::class)->queue($site, $user, ['mode' => 'safe']);

        $home->refresh();

        $this->assertSame('Hand edited heading', $home->content[$keys['h2']]);
        $this->assertSame('A short page about the fixture.', $site->pages()->where('path', '/about')->firstOrFail()->content[$keys['about_p']]);
    }

    public function test_rewrite_everything_replaces_hand_edits(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $keys = $this->keys($site);
        $this->fakeAi($keys);

        $home = $site->pages()->where('path', '/')->firstOrFail();
        $home->content = [$keys['h2'] => 'Hand edited heading'];
        $home->saveQuietly();

        app(CopyGenerator::class)->queue($site, $user, ['mode' => 'all']);

        $this->assertSame('What we do', $home->fresh()->content[$keys['h2']]);
    }

    public function test_undo_restores_the_previous_copy(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $keys = $this->keys($site);
        $this->fakeAi($keys);

        $home = $site->pages()->where('path', '/')->firstOrFail();

        app(CopyGenerator::class)->queue($site, $user);

        $generation = $site->copyGenerations()->latest('id')->firstOrFail();
        $this->assertTrue($generation->canUndo());

        app(CopyGenerator::class)->undo($generation);

        $home->refresh();

        $this->assertArrayNotHasKey($keys['h2'], $home->content ?? []);
        $this->assertEmpty($home->seo);
        $this->assertNull($site->fresh()->description);
        $this->assertSame(SiteCopyGeneration::STATUS_UNDONE, $generation->fresh()->status);
    }

    public function test_owner_can_see_progress_and_undo_from_the_copy_page(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $keys = $this->keys($site);
        $this->fakeAi($keys);

        $this->actingAs($user)
            ->post(route('sites.copy.generate', $site))
            ->assertRedirect(route('sites.copy.show', $site));

        $this->actingAs($user)
            ->get(route('sites.copy.show', $site))
            ->assertOk()
            ->assertSee('Your website copy is ready.');

        $this->actingAs($user)
            ->getJson(route('sites.copy.status', $site))
            ->assertOk()
            ->assertJson(['status' => SiteCopyGeneration::STATUS_APPLIED, 'running' => false]);

        $this->actingAs($user)
            ->post(route('sites.copy.undo', $site))
            ->assertRedirect(route('sites.copy.show', $site));

        $this->assertSame(SiteCopyGeneration::STATUS_UNDONE, $site->copyGenerations()->latest('id')->first()->status);
    }

    public function test_very_short_answers_still_generate_copy(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        app(SiteBrief::class)->save($site, ['what_you_do' => 'Bread']);

        $keys = $this->keys($site);
        $this->fakeAi($keys);

        app(CopyGenerator::class)->queue($site, $user);

        $generation = $site->copyGenerations()->latest('id')->firstOrFail();

        $this->assertSame(SiteCopyGeneration::STATUS_APPLIED, $generation->status, (string) $generation->error);
        $this->assertSame('What we do', $site->pages()->where('path', '/')->firstOrFail()->content[$keys['h2']]);
    }

    public function test_copy_page_reports_template_text_left_in_place(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $keys = $this->keys($site);
        $this->fakeAi($keys);

        app(CopyGenerator::class)->queue($site, $user);

        $generation = $site->copyGenerations()->latest('id')->firstOrFail();
        $kept = (array) ($generation->generated['kept'] ?? []);
        $labels = collect((array) ($kept['pages'] ?? []))
            ->flatMap(fn (array $page) => (array) ($page['labels'] ?? []))
            ->all();

        $this->assertGreaterThan(0, (int) ($kept['count'] ?? 0));
        $this->assertNotEmpty($labels);

        $home = $site->pages()->where('path', '/')->firstOrFail();
        $h2 = collect(app(SiteContent::class)->fieldsFor($home))->firstWhere('tag', 'h2');

        $this->assertNotNull($h2);
        $this->assertNotContains($h2['label'], $labels);

        $this->actingAs($user)
            ->get(route('sites.copy.show', $site))
            ->assertOk()
            ->assertSee('Template text left in place')
            ->assertSee('More detail in your answers');

        app(CopyGenerator::class)->undo($generation);

        $this->actingAs($user)
            ->get(route('sites.copy.show', $site))
            ->assertOk()
            ->assertDontSee('Template text left in place');
    }

    public function test_generation_is_refused_without_a_completed_brief(): void
    {
        $user = User::factory()->create();

        $site = Site::factory()->for($user)->withPages('repeater')->create([
            'name' => 'Repeater Demo',
            'slug' => 'repeater-demo-2',
        ]);

        $this->actingAs($user)
            ->post(route('sites.copy.generate', $site))
            ->assertRedirect(route('sites.copy.show', $site))
            ->assertSessionHasErrors('copy');

        $this->assertSame(0, $site->copyGenerations()->count());
    }
}
