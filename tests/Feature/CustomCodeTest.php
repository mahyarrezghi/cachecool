<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\StaticPageCache;
use App\Support\CustomCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class CustomCodeTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Demo Site',
            'slug' => 'demo',
        ], $attributes));
    }

    private function host(): string
    {
        return 'demo.'.Site::baseDomain();
    }

    public function test_owner_can_add_head_and_body_code(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $head = '<meta name="custom-head" content="yes">';
        $body = '<script>window.customBody = "loaded";</script>';

        $this->actingAs($user)
            ->patch(route('sites.custom-code.update', $site), [
                'custom_code_head' => $head,
                'custom_code_body' => $body,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($head, $site->fresh()->settings['custom_code']['head']);
        $this->assertSame($body, $site->fresh()->settings['custom_code']['body']);

        $response = $this->get('http://'.$this->host().'/')->assertOk();
        $html = $response->getContent();

        $response->assertSee($head, false);
        $response->assertSee($body, false);
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, $head));
        $this->assertLessThan(strpos($html, '</body>'), strpos($html, $body));

        $cached = app(StaticPageCache::class)->filePath($this->host(), '/');
        $this->assertFileExists($cached);
        $this->assertStringContainsString($head, (string) file_get_contents($cached));
        $this->assertStringContainsString($body, (string) file_get_contents($cached));
    }

    public function test_clearing_custom_code_removes_it_and_clears_the_static_cache(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, [
            'settings' => [
                'custom_code' => [
                    'head' => '<meta name="custom-head" content="yes">',
                    'body' => '<div id="custom-body">Custom</div>',
                ],
            ],
        ]);

        $this->get('http://'.$this->host().'/')->assertOk()->assertSee('id="custom-body"', false);

        $cached = app(StaticPageCache::class)->filePath($this->host(), '/');
        $this->assertFileExists($cached);

        $this->actingAs($user)
            ->patch(route('sites.custom-code.update', $site), [
                'custom_code_head' => '',
                'custom_code_body' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('custom_code', $site->fresh()->settings);
        $this->assertFileDoesNotExist($cached);

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertDontSee('custom-head', false)
            ->assertDontSee('custom-body', false);
    }

    public function test_custom_code_is_rendered_on_the_404_page(): void
    {
        $site = $this->makeSite(User::factory()->create(), [
            'settings' => [
                'custom_code' => [
                    'head' => '<meta name="not-found-code" content="yes">',
                    'body' => '<div id="not-found-code">Missing page</div>',
                ],
            ],
        ]);

        $this->get('http://'.$this->host().'/does-not-exist')
            ->assertNotFound()
            ->assertSee('not-found-code', false);
    }

    public function test_custom_code_length_is_validated(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->patch(route('sites.custom-code.update', $site), [
                'custom_code_head' => str_repeat('x', CustomCode::MAX_LENGTH + 1),
            ])
            ->assertSessionHasErrors('custom_code_head');
    }

    public function test_other_users_cannot_change_custom_code(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->patch(route('sites.custom-code.update', $site), ['custom_code_head' => '<meta name="x">'])
            ->assertForbidden();
    }

    public function test_guests_cannot_change_custom_code(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->patch(route('sites.custom-code.update', $site), ['custom_code_head' => '<meta name="x">'])
            ->assertRedirect(route('login'));
    }
}
