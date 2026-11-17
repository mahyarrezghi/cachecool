<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneSiteUploadsTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, string $slug = 'demo'): Site
    {
        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create([
            'name' => 'Demo Site',
            'slug' => $slug,
            'template_slug' => 'northwind',
        ]);

        foreach ($repository->pages('northwind') as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['title'],
            ]);
        }

        return $site;
    }

    private function oldFile(string $path): void
    {
        $disk = Storage::disk('public');
        $disk->put($path, 'image');
        touch($disk->path($path), now()->subDays(2)->timestamp);
    }

    public function test_it_deletes_unreferenced_old_files_and_keeps_referenced_ones(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $this->oldFile('sites/'.$site->id.'/keep.png');
        $this->oldFile('sites/'.$site->id.'/old.png');

        $disk->put('sites/'.$site->id.'/recent.png', 'image');

        $site->pages()->where('path', '/')->firstOrFail()->update([
            'content' => [
                'hero.image' => ['src' => '/storage/sites/'.$site->id.'/keep.png', 'alt' => ''],
            ],
            'seo' => [
                'og_image' => 'https://demo.example.com/storage/sites/'.$site->id.'/keep.png',
            ],
        ]);

        $this->artisan('sites:prune-uploads')->assertExitCode(0);

        $this->assertTrue($disk->exists('sites/'.$site->id.'/keep.png'));
        $this->assertFalse($disk->exists('sites/'.$site->id.'/old.png'));
        $this->assertTrue($disk->exists('sites/'.$site->id.'/recent.png'));
    }

    public function test_it_keeps_files_referenced_by_another_site(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $owner = $this->makeSite($user, 'owner');
        $other = $this->makeSite($user, 'other');
        $disk = Storage::disk('public');

        $this->oldFile('sites/'.$owner->id.'/shared.png');

        $other->pages()->where('path', '/')->firstOrFail()->update([
            'content' => [
                'hero.image' => ['src' => '/storage/sites/'.$owner->id.'/shared.png', 'alt' => ''],
            ],
        ]);

        $this->artisan('sites:prune-uploads')->assertExitCode(0);

        $this->assertTrue($disk->exists('sites/'.$owner->id.'/shared.png'));
    }

    public function test_it_removes_directories_for_sites_that_no_longer_exist(): void
    {
        Storage::fake('public');

        $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $this->oldFile('sites/999999/orphan.png');

        $this->artisan('sites:prune-uploads')->assertExitCode(0);

        $this->assertFalse($disk->exists('sites/999999/orphan.png'));
        $this->assertFalse($disk->directoryExists('sites/999999'));
    }

    public function test_dry_run_deletes_nothing(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $this->oldFile('sites/'.$site->id.'/old.png');

        $this->artisan('sites:prune-uploads', ['--dry-run' => true])
            ->expectsOutputToContain('Would delete')
            ->assertExitCode(0);

        $this->assertTrue($disk->exists('sites/'.$site->id.'/old.png'));
    }

    public function test_hours_option_overrides_the_grace_period(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $disk->put('sites/'.$site->id.'/two-hours.png', 'image');
        touch($disk->path('sites/'.$site->id.'/two-hours.png'), now()->subHours(2)->timestamp);

        $this->artisan('sites:prune-uploads', ['--hours' => 1])->assertExitCode(0);

        $this->assertFalse($disk->exists('sites/'.$site->id.'/two-hours.png'));
    }
}
