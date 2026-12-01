<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AiSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TemplateSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Settings::set(AiSettings::BASE_URL, 'https://api.example.test/v1');
        app(AiSettings::class)->storeApiKey('sk-test-key');
    }

    public function test_the_suggested_category_is_put_first_on_the_create_page(): void
    {
        Http::fake([
            '*' => Http::response($this->jevReply('local_services')),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('sites.templates.suggest'), ['business' => 'We clean homes across Leeds.'])
            ->assertRedirect(route('sites.create', ['category' => 'Local Services']));

        Http::assertSent(function (Request $request) {
            return str_ends_with($request->url(), '/v1/systemone')
                && $request['model'] === 'jev-1.14.0'
                && $request['state']['business']['description'] === 'We clean homes across Leeds.'
                && $request['questions']['category']['type'] === 'choice'
                && isset($request['questions']['category']['criteria']['local_services']);
        });

        $this->get(route('sites.create', ['category' => 'Local Services']))
            ->assertOk()
            ->assertSee('Best fit:')
            ->assertSee('Suggested')
            ->assertSeeInOrder(['Local Services', 'Agency & Studio']);
    }

    public function test_an_unknown_category_asks_the_user_to_pick_a_template(): void
    {
        Http::fake([
            '*' => Http::response($this->jevReply('not_a_real_category')),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('sites.templates.suggest'), ['business' => 'We clean homes across Leeds.'])
            ->assertRedirect(route('sites.create'))
            ->assertSessionHasErrors('business');
    }

    public function test_a_provider_error_does_not_block_the_create_page(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Upstream unavailable']], 500),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('sites.templates.suggest'), ['business' => 'We clean homes across Leeds.'])
            ->assertRedirect(route('sites.create'))
            ->assertSessionHasErrors('business');
    }

    public function test_a_short_description_does_not_open_the_create_modal(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->from(route('sites.create'))
            ->post(route('sites.templates.suggest'), ['business' => 'plumber'])
            ->assertRedirect(route('sites.create'))
            ->assertSessionHasErrors('business')
            ->assertSessionDoesntHaveErrors('description');

        Http::assertNothingSent();
    }

    public function test_suggestions_are_hidden_and_not_sent_when_the_provider_is_not_configured(): void
    {
        config(['ai.api_key' => null]);
        Settings::set(AiSettings::API_KEY, null);
        Http::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('sites.create'))
            ->assertOk()
            ->assertDontSee('Not sure which template?');

        $this->actingAs($user)
            ->post(route('sites.templates.suggest'), ['business' => 'We clean homes across Leeds.'])
            ->assertRedirect(route('sites.create'))
            ->assertSessionHasErrors('business');

        Http::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function jevReply(string $choice): array
    {
        return [
            'model' => 'jev-1.14.0',
            'answers' => [
                'category' => [
                    'type' => 'choice',
                    'choice' => $choice,
                    'confidence' => 0.9,
                    'probabilities' => [$choice => 0.9],
                ],
            ],
        ];
    }
}
