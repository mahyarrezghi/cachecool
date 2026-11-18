<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class AssetUrlNormalizationTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    public function test_new_uploads_return_relative_storage_urls(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages()->create([
            'name' => 'Upload Site',
            'slug' => 'upload-site',
        ]);

        $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 400, 300),
        ])->assertOk();

        $this->assertStringStartsWith('/storage/sites/'.$site->id.'/', $response->json('url'));
    }

    public function test_command_rewrites_existing_absolute_storage_urls(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->withPages()->create([
            'name' => 'Asset Site',
            'slug' => 'asset-site',
        ]);

        $siteId = $site->id;
        $page = $site->pages()->firstOrFail();
        $absolute = Site::urlFor(Site::appHost()).'/storage/sites/'.$siteId.'/hero.jpg';

        $page->forceFill([
            'content' => ['image' => ['src' => $absolute, 'alt' => 'Hero']],
            'seo' => ['og_image' => $absolute],
        ])->save();

        $site->forceFill([
            'settings' => ['favicon' => $absolute],
        ])->save();

        $this->artisan('sites:normalize-asset-urls')->assertExitCode(0);

        $this->assertSame('/storage/sites/'.$siteId.'/hero.jpg', $page->fresh()->content['image']['src']);
        $this->assertSame('/storage/sites/'.$siteId.'/hero.jpg', $page->fresh()->seo['og_image']);
        $this->assertSame('/storage/sites/'.$siteId.'/hero.jpg', $site->fresh()->settings['favicon']);
    }
}
