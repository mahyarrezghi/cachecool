<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Sites\SiteAssets;
use App\Services\Sites\UserStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class StorageUsageTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    public function test_uploading_and_pruning_files_keeps_the_site_counter_in_sync(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $url = app(SiteAssets::class)->store($site, UploadedFile::fake()->createWithContent('photo.jpg', str_repeat('a', 4096)));

        $this->assertSame(4096, (int) $site->refresh()->bytes_used);
        $this->assertStringContainsString('/sites/'.$site->id.'/', $url);

        $path = Storage::disk('public')->path(Str::after($url, '/storage/'));
        touch($path, now()->subDay()->getTimestamp());

        $site->forceFill(['settings' => []])->save();

        app(SiteAssets::class)->pruneUnused(0);

        $this->assertSame(0, (int) $site->refresh()->bytes_used);
    }

    public function test_site_quota_reads_the_stored_counter(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->ensurePaidPlan($user, ['storage_mb' => 1]);

        Site::factory()->for($user)->create(['bytes_used' => 1024 * 1024]);

        $storage = app(UserStorage::class);

        $this->assertSame(1024 * 1024, $storage->siteBytes($user));
        $this->assertFalse($storage->canStoreSiteFile($user, 1));
    }

    public function test_ticket_attachments_update_and_release_the_users_counter(): void
    {
        Storage::fake('local');
        Mail::fake();

        $user = User::factory()->create();

        $this->actingAs($user)->post(route('support.store'), [
            'subject' => 'Need help',
            'message' => 'Please check this.',
            'attachments' => [UploadedFile::fake()->create('log.zip', 10, 'application/zip')],
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::query()->where('user_id', $user->id)->firstOrFail();
        $bytes = (int) $ticket->attachments()->sum('size');

        $this->assertSame(10240, $bytes);
        $this->assertSame($bytes, (int) $user->refresh()->ticket_bytes_used);

        $ticket->delete();

        $this->assertSame(0, (int) $user->refresh()->ticket_bytes_used);
    }

    public function test_reconcile_repairs_corrupted_counters(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['ticket_bytes_used' => 999]);
        $site = Site::factory()->for($user)->create(['bytes_used' => 500]);

        Storage::disk('public')->put('sites/'.$site->id.'/old.jpg', str_repeat('a', 2048));

        $ticket = $user->tickets()->save(Ticket::factory()->make());
        $ticket->attachments()->create([
            'user_id' => $user->id,
            'original_name' => 'log.zip',
            'path' => 'tickets/'.$ticket->id.'/log.zip',
            'mime_type' => 'application/zip',
            'size' => 512,
        ]);

        $this->artisan('storage:reconcile')->assertSuccessful();

        $this->assertSame(2048, (int) $site->refresh()->bytes_used);
        $this->assertSame(512, (int) $user->refresh()->ticket_bytes_used);
    }
}
