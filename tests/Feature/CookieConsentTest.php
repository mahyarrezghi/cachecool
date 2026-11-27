<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\StaticPageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class CookieConsentTest extends TestCase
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

    public function test_cookie_banner_is_hidden_by_default(): void
    {
        $this->makeSite(User::factory()->create());

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertDontSee('cc-cookie-banner', false);
    }

    public function test_owner_can_enable_the_cookie_banner(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->patch(route('sites.cookie.update', $site), [
                'cookie_consent_enabled' => '1',
                'cookie_consent_message' => 'We use cookies to run this site.',
                'cookie_consent_accept_label' => 'Got it',
                'cookie_consent_policy_url' => '/cookies',
                'cookie_consent_policy_label' => 'Read the policy',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = $site->fresh()->settings['cookie_consent'];

        $this->assertTrue($settings['enabled']);
        $this->assertSame('We use cookies to run this site.', $settings['message']);
        $this->assertSame('Got it', $settings['accept_label']);
        $this->assertSame('/cookies', $settings['policy_url']);
        $this->assertSame('Read the policy', $settings['policy_label']);

        $response = $this->get('http://'.$this->host().'/')->assertOk();

        $response->assertSee('cc-cookie-banner', false);
        $response->assertSee('We use cookies to run this site.', false);
        $response->assertSee('Got it', false);
        $response->assertSee('href="/cookies"', false);
        $response->assertSee('Read the policy', false);
        $response->assertSee('data-cc-cookie-accept', false);
        $response->assertSee('cc-cookie-consent:'.$site->uuid, false);

        $cached = app(StaticPageCache::class)->filePath($this->host(), '/');
        $this->assertFileExists($cached);
        $this->assertStringContainsString('cc-cookie-banner', (string) file_get_contents($cached));
    }

    public function test_disabling_the_banner_clears_the_static_cache(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, ['settings' => ['cookie_consent' => ['enabled' => true]]]);

        $this->get('http://'.$this->host().'/')->assertOk()->assertSee('cc-cookie-banner', false);

        $cached = app(StaticPageCache::class)->filePath($this->host(), '/');
        $this->assertFileExists($cached);

        $this->actingAs($user)
            ->patch(route('sites.cookie.update', $site), [])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($site->fresh()->settings['cookie_consent']['enabled']);
        $this->assertFileDoesNotExist($cached);

        $this->get('http://'.$this->host().'/')
            ->assertOk()
            ->assertDontSee('cc-cookie-banner', false);
    }

    public function test_banner_text_is_escaped_and_unsafe_policy_urls_are_rejected(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, [
            'settings' => [
                'cookie_consent' => [
                    'enabled' => true,
                    'message' => '<script>alert(1)</script>',
                    'accept_label' => '<b>Accept</b>',
                    'policy_url' => '/cookies',
                    'policy_label' => '<i>Policy</i>',
                ],
            ],
        ]);

        $response = $this->get('http://'.$this->host().'/')->assertOk();

        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<b>Accept</b>', false);
        $response->assertSee('&lt;b&gt;Accept&lt;/b&gt;', false);
        $response->assertDontSee('<i>Policy</i>', false);
        $response->assertSee('&lt;i&gt;Policy&lt;/i&gt;', false);

        $this->actingAs($user)
            ->patch(route('sites.cookie.update', $site), [
                'cookie_consent_enabled' => '1',
                'cookie_consent_policy_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('cookie_consent_policy_url');
    }

    public function test_other_users_cannot_change_cookie_consent(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->patch(route('sites.cookie.update', $site), ['cookie_consent_enabled' => '1'])
            ->assertForbidden();
    }

    public function test_guests_cannot_change_cookie_consent(): void
    {
        $site = $this->makeSite(User::factory()->create());

        $this->patch(route('sites.cookie.update', $site), ['cookie_consent_enabled' => '1'])
            ->assertRedirect(route('login'));
    }
}
