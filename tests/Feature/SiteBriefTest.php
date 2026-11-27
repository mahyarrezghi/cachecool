<?php

namespace Tests\Feature;

use App\Jobs\GenerateSiteCopy;
use App\Models\Site;
use App\Models\User;
use App\Services\Sites\SiteBrief;
use App\Support\AiSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SiteBriefTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, string $template = 'copper-crumb'): Site
    {
        return Site::factory()->for($user)->withPages($template)->create([
            'name' => 'Copper Demo',
            'slug' => 'copper-demo',
        ]);
    }

    private function enableAssistant(): void
    {
        Settings::set(AiSettings::ENABLED, '1');
        Settings::set(AiSettings::BASE_URL, 'https://api.example.test/v1');
        Settings::set(AiSettings::MODEL, 'example-model');
        app(AiSettings::class)->storeApiKey('sk-secret-value');
    }

    public function test_owner_sees_core_and_template_questions(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->get(route('sites.brief.edit', $site))
            ->assertOk()
            ->assertSee('A sentence or two per answer')
            ->assertSee('Short answers still work')
            ->assertSee('What do you do?')
            ->assertSee('What is on the menu?')
            ->assertSee('Copper & Crumb details');
    }

    public function test_answers_are_saved_in_site_settings(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->put(route('sites.brief.update', $site), [
                'business_name' => 'Copper & Crumb',
                'what_you_do' => 'A neighbourhood bakery and coffee bar.',
                'tpl_menu' => "Sourdough — £5\nCroissant — £3.50",
            ])
            ->assertRedirect(route('sites.brief.edit', $site));

        $answers = app(SiteBrief::class)->answers($site->fresh());

        $this->assertSame('Copper & Crumb', $answers['business_name']);
        $this->assertSame('A neighbourhood bakery and coffee bar.', $answers['what_you_do']);
        $this->assertStringContainsString('Sourdough', $answers['tpl_menu']);
        $this->assertTrue(app(SiteBrief::class)->isComplete($site->fresh()));
    }

    public function test_required_answers_are_validated(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->put(route('sites.brief.update', $site), [
                'what_you_do' => '',
                'tpl_menu' => '',
            ])
            ->assertSessionHasErrors(['what_you_do', 'tpl_menu']);
    }

    public function test_template_answers_are_cleared_when_the_template_changes(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $brief = app(SiteBrief::class);

        $brief->save($site, [
            'what_you_do' => 'A neighbourhood bakery.',
            'tpl_menu' => 'Sourdough — £5',
        ]);

        $site->template_slug = 'northwind';
        $site->save();

        $brief->save($site->fresh(), ['what_you_do' => 'A neighbourhood bakery.']);

        $answers = $brief->answers($site->fresh());

        $this->assertSame('A neighbourhood bakery.', $answers['what_you_do']);
        $this->assertArrayNotHasKey('tpl_menu', $answers);
    }

    public function test_strangers_cannot_read_or_change_the_brief(): void
    {
        $site = $this->makeSite(User::factory()->create());
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get(route('sites.brief.edit', $site))->assertForbidden();
        $this->actingAs($intruder)->put(route('sites.brief.update', $site), ['what_you_do' => 'Hi'])->assertForbidden();
    }

    public function test_saving_with_generate_queues_the_copy_job(): void
    {
        Queue::fake();
        $this->enableAssistant();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->put(route('sites.brief.update', $site), [
                'business_name' => 'Copper & Crumb',
                'what_you_do' => 'A neighbourhood bakery.',
                'tpl_menu' => 'Sourdough — £5',
                '_generate' => '1',
            ])
            ->assertRedirect(route('sites.copy.show', $site));

        Queue::assertPushed(GenerateSiteCopy::class);
        $this->assertSame(1, $site->copyGenerations()->count());
    }

    public function test_generate_is_skipped_when_the_assistant_is_disabled(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->put(route('sites.brief.update', $site), [
                'business_name' => 'Copper & Crumb',
                'what_you_do' => 'A neighbourhood bakery.',
                'tpl_menu' => 'Sourdough — £5',
                '_generate' => '1',
            ])
            ->assertRedirect(route('sites.brief.edit', $site))
            ->assertSessionHas('status');

        Queue::assertNothingPushed();
        $this->assertSame(0, $site->copyGenerations()->count());
    }

    public function test_sites_list_nudges_for_a_missing_brief(): void
    {
        $this->enableAssistant();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->get(route('sites.index'))
            ->assertOk()
            ->assertSee('Copy needed')
            ->assertSee(route('sites.brief.edit', $site), false);

        app(SiteBrief::class)->save($site, [
            'what_you_do' => 'A neighbourhood bakery.',
            'tpl_menu' => 'Sourdough — £5',
        ]);

        $this->actingAs($user)
            ->get(route('sites.index'))
            ->assertOk()
            ->assertDontSee('Copy needed');
    }

    public function test_new_sites_open_the_brief_when_the_assistant_is_enabled(): void
    {
        $this->enableAssistant();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/sites', [
            'template' => 'copper-crumb',
            'name' => 'Copper Demo',
            'slug' => 'copper-demo',
            'contact_email' => 'hello@copper.test',
        ]);

        $site = Site::where('slug', 'copper-demo')->firstOrFail();

        $response->assertRedirect(route('sites.brief.edit', $site));
    }
}
