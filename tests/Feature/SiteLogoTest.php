<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\HtmlDocument;
use App\Services\Templates\Renderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteLogoTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        return Site::factory()->for($user)->withPages('aperture')->create(array_merge([
            'name' => 'Acme Studio',
            'slug' => 'acme-studio',
        ], $attributes));
    }

    /**
     * @return array{0: \DOMDocument, 1: \DOMXPath}
     */
    private function render(Site $site): array
    {
        $page = $site->pages()->where('path', '/')->firstOrFail();
        $dom = HtmlDocument::load(app(Renderer::class)->render($site, $page));

        return [$dom, HtmlDocument::xpath($dom)];
    }

    public function test_header_and_footer_logos_can_be_uploaded_from_site_settings(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->patch(route('sites.logo.update', $site), [
                'target' => 'header',
                'file' => UploadedFile::fake()->image('header-logo.png', 400, 120),
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->patch(route('sites.logo.update', $site), [
                'target' => 'footer',
                'file' => UploadedFile::fake()->image('footer-logo.png', 300, 90),
            ])
            ->assertRedirect();

        $site->refresh();
        $headerLogo = $site->settings['logo'];
        $footerLogo = $site->settings['footer_logo'];

        $this->assertStringContainsString('sites/'.$site->id, $headerLogo);
        $this->assertStringContainsString('sites/'.$site->id, $footerLogo);
        $this->assertNotSame($headerLogo, $footerLogo);

        [, $xpath] = $this->render($site);

        $headerImages = $xpath->query('//header//img[contains(@class, "cc-site-logo")]');
        $footerImages = $xpath->query('//footer//img[contains(@class, "cc-site-logo")]');

        $this->assertSame(1, $headerImages->length);
        $this->assertSame(1, $footerImages->length);
        $this->assertStringContainsString($headerLogo, $headerImages->item(0)->getAttribute('src'));
        $this->assertStringContainsString($footerLogo, $footerImages->item(0)->getAttribute('src'));
        $this->assertStringStartsWith($site->primaryUrl(), $headerImages->item(0)->getAttribute('src'));

        $this->assertStringNotContainsString('Photography & Film', $xpath->query('//header')->item(0)->textContent);
        $this->assertStringContainsString(
            'Portrait, editorial and wedding photography',
            $xpath->query('//footer')->item(0)->textContent
        );
    }

    public function test_footer_logo_falls_back_to_header_logo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('sites/12/logo.png', 'logo');

        $user = User::factory()->create();
        $site = $this->makeSite($user, [
            'settings' => ['logo' => '/storage/sites/12/logo.png'],
        ]);

        [, $xpath] = $this->render($site);

        $headerImages = $xpath->query('//header//img[contains(@class, "cc-site-logo")]');
        $footerImages = $xpath->query('//footer//img[contains(@class, "cc-site-logo")]');

        $this->assertSame(1, $headerImages->length);
        $this->assertSame(1, $footerImages->length);
        $this->assertStringContainsString('/storage/sites/12/logo.png', $footerImages->item(0)->getAttribute('src'));
    }

    public function test_footer_only_logo_leaves_the_header_brand_intact(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('sites/12/footer.png', 'logo');

        $user = User::factory()->create();
        $site = $this->makeSite($user, [
            'settings' => ['footer_logo' => '/storage/sites/12/footer.png'],
        ]);

        [, $xpath] = $this->render($site);

        $this->assertSame(0, $xpath->query('//header//img[contains(@class, "cc-site-logo")]')->length);
        $this->assertSame(1, $xpath->query('//footer//img[contains(@class, "cc-site-logo")]')->length);
        $this->assertStringContainsString('Photography & Film', $xpath->query('//header')->item(0)->textContent);
    }

    public function test_missing_logo_file_leaves_the_brand_intact(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user, [
            'settings' => ['logo' => '/storage/sites/12/missing.png'],
        ]);

        [, $xpath] = $this->render($site);

        $this->assertSame(0, $xpath->query('//header//img[contains(@class, "cc-site-logo")]')->length);
        $this->assertSame(0, $xpath->query('//footer//img[contains(@class, "cc-site-logo")]')->length);
        $this->assertStringContainsString('Photography & Film', $xpath->query('//header')->item(0)->textContent);
    }

    public function test_editor_logo_upload_and_removal_return_json(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $response = $this->actingAs($user)
            ->patch(route('sites.logo.update', $site), [
                'target' => 'footer',
                'file' => UploadedFile::fake()->image('footer-logo.png', 300, 90),
            ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonStructure(['url', 'target']);
        $this->assertSame('footer', $response->json('target'));
        $this->assertNotEmpty($site->fresh()->settings['footer_logo']);

        $this->actingAs($user)
            ->patchJson(route('sites.logo.update', $site), ['target' => 'footer', 'remove' => true])
            ->assertOk()
            ->assertJson(['url' => null, 'target' => 'footer']);

        $this->assertArrayNotHasKey('footer_logo', $site->fresh()->settings ?? []);
    }

    public function test_logo_upload_requires_site_ownership(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $site = $this->makeSite($owner);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)
            ->patch(route('sites.logo.update', $site), [
                'target' => 'header',
                'file' => UploadedFile::fake()->image('logo.png', 200, 80),
            ])
            ->assertForbidden();
    }

    public function test_templates_with_a_footer_logo_slot_render_the_footer_logo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('sites/1/footer.png', 'logo');

        $slugs = [
            'bastion', 'bloom', 'brightline', 'codefield', 'habitly', 'halden-rowe',
            'loop-social', 'meridian', 'mira', 'nimbus', 'northfold', 'northstack',
            'northwind', 'prismo', 'relay', 'sendwell', 'stillday', 'sunday-sum',
            'tabnook', 'tandem',
        ];

        $user = User::factory()->create();

        foreach ($slugs as $slug) {
            $site = Site::factory()->for($user)->withPages($slug)->create([
                'settings' => ['footer_logo' => '/storage/sites/1/footer.png'],
            ]);

            [, $xpath] = $this->render($site);

            $this->assertSame(
                1,
                $xpath->query('//footer//img[contains(@class, "cc-site-logo")]')->length,
                "{$slug} does not render a footer logo."
            );
        }
    }
}
