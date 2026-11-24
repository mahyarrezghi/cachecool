<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Sites\ImageOptimizer;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class ImageOptimizationTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    public function test_large_uploads_are_resized_before_storage(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'image-site']);

        $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 3000, 1000),
        ])->assertOk();

        $path = str_replace('/storage/', '', $response->json('url'));
        $size = getimagesize(Storage::disk('public')->path($path));

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(IMAGETYPE_WEBP, $size[2]);
        $this->assertSame(2400, $size[0]);
        $this->assertSame(800, $size[1]);
    }

    public function test_small_uploads_are_not_upscaled(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'small-image-site']);

        $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 400, 300),
        ])->assertOk();

        $path = str_replace('/storage/', '', $response->json('url'));
        $size = getimagesize(Storage::disk('public')->path($path));

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(IMAGETYPE_WEBP, $size[2]);
        $this->assertSame(400, $size[0]);
        $this->assertSame(300, $size[1]);
    }

    public function test_uploaded_jpegs_are_stored_as_webp(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'jpeg-image-site']);

        $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('photo.jpg', 400, 300),
        ])->assertOk();

        $path = str_replace('/storage/', '', $response->json('url'));
        $size = getimagesize(Storage::disk('public')->path($path));

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(IMAGETYPE_WEBP, $size[2]);
    }

    public function test_uploaded_gifs_keep_their_format(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'gif-image-site']);

        $temporary = tempnam(sys_get_temp_dir(), 'cc-gif-').'.gif';
        $image = imagecreatetruecolor(400, 300);
        imagegif($image, $temporary);
        imagedestroy($image);

        try {
            $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
                'file' => new UploadedFile($temporary, 'animation.gif', 'image/gif', null, true),
            ])->assertOk();

            $path = str_replace('/storage/', '', $response->json('url'));
            $size = getimagesize(Storage::disk('public')->path($path));

            $this->assertStringEndsWith('.gif', $path);
            $this->assertSame(IMAGETYPE_GIF, $size[2]);
        } finally {
            @unlink($temporary);
        }
    }

    public function test_uploads_keep_their_format_when_optimization_is_disabled(): void
    {
        Storage::fake('public');
        Settings::set('image_optimize', '0');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = Site::factory()->for($user)->withPages()->create(['slug' => 'unoptimized-image-site']);

        $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 400, 300),
        ])->assertOk();

        $path = str_replace('/storage/', '', $response->json('url'));
        $size = getimagesize(Storage::disk('public')->path($path));

        $this->assertStringEndsWith('.png', $path);
        $this->assertSame(IMAGETYPE_PNG, $size[2]);
    }

    public function test_gifs_are_left_untouched(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cc-gif-').'.gif';
        $image = imagecreatetruecolor(3000, 1000);
        imagegif($image, $path);
        imagedestroy($image);

        $this->assertNull(app(ImageOptimizer::class)->optimize($path));

        @unlink($path);
    }

    public function test_command_dry_run_leaves_files_and_real_run_resizes_them(): void
    {
        Storage::fake('public');

        $path = 'sites/1/hero.png';
        Storage::disk('public')->makeDirectory('sites/1');
        $image = imagecreatetruecolor(3000, 1000);
        imagepng($image, Storage::disk('public')->path($path));
        imagedestroy($image);

        $this->artisan('sites:optimize-images', ['--dry-run' => true])->assertSuccessful();

        $size = getimagesize(Storage::disk('public')->path($path));
        $this->assertSame(3000, $size[0]);

        $this->artisan('sites:optimize-images')->assertSuccessful();

        $size = getimagesize(Storage::disk('public')->path($path));
        $this->assertSame(IMAGETYPE_PNG, $size[2]);
        $this->assertSame(2400, $size[0]);
        $this->assertSame(800, $size[1]);
    }
}
