<?php

namespace Tests\Feature;

use App\Models\CronRun;
use App\Models\Site;
use App\Models\User;
use App\Support\CronTokens;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CronEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user): Site
    {
        return Site::factory()->for($user)->withPages()->create([
            'name' => 'Demo Site',
            'slug' => 'demo',
        ]);
    }

    private function cronUrl(string $token): string
    {
        return 'http://'.Site::appHost().'/cron/'.$token;
    }

    private function cronHeaderUrl(): string
    {
        return 'http://'.Site::appHost().'/cron';
    }

    public function test_a_valid_token_runs_its_task(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $disk->put('sites/'.$site->id.'/old.png', 'image');
        touch($disk->path('sites/'.$site->id.'/old.png'), now()->subDays(2)->timestamp);

        $token = CronTokens::tokenFor('prune-uploads');

        $this->get($this->cronUrl($token))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Deleted');

        $this->assertFalse($disk->exists('sites/'.$site->id.'/old.png'));

        $this->assertDatabaseHas('cron_runs', [
            'task' => 'prune-uploads',
            'status' => 'success',
        ]);
        $this->assertNotNull(CronRun::query()->where('task', 'prune-uploads')->first()?->finished_at);
    }

    public function test_a_wrong_token_does_nothing(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $disk->put('sites/'.$site->id.'/old.png', 'image');
        touch($disk->path('sites/'.$site->id.'/old.png'), now()->subDays(2)->timestamp);

        CronTokens::tokenFor('prune-uploads');

        $this->get($this->cronUrl('not-the-token'))->assertNotFound();

        $this->assertTrue($disk->exists('sites/'.$site->id.'/old.png'));
    }

    public function test_the_cron_url_does_not_run_on_a_tenant_host(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $disk->put('sites/'.$site->id.'/old.png', 'image');
        touch($disk->path('sites/'.$site->id.'/old.png'), now()->subDays(2)->timestamp);

        $token = CronTokens::tokenFor('prune-uploads');

        $this->get('http://demo.'.Site::baseDomain().'/cron/'.$token)->assertNotFound();

        $this->assertTrue($disk->exists('sites/'.$site->id.'/old.png'));
    }

    public function test_a_task_runs_with_the_token_header(): void
    {
        Storage::fake('public');

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $disk->put('sites/'.$site->id.'/old.png', 'image');
        touch($disk->path('sites/'.$site->id.'/old.png'), now()->subDays(2)->timestamp);

        $token = CronTokens::tokenFor('prune-uploads');

        $this->withHeader('X-Cron-Token', $token)
            ->post($this->cronHeaderUrl())
            ->assertOk()
            ->assertSee('Deleted');

        $this->assertFalse($disk->exists('sites/'.$site->id.'/old.png'));
        $this->assertDatabaseHas('cron_runs', [
            'task' => 'prune-uploads',
            'status' => 'success',
        ]);
    }

    public function test_the_header_route_rejects_missing_or_wrong_tokens(): void
    {
        CronTokens::tokenFor('prune-uploads');

        $this->post($this->cronHeaderUrl())->assertNotFound();
        $this->withHeader('X-Cron-Token', 'wrong')->post($this->cronHeaderUrl())->assertNotFound();
    }

    public function test_the_url_token_can_be_disabled(): void
    {
        config(['cron.allow_url_token' => false]);

        $token = CronTokens::tokenFor('prune-uploads');

        $this->get($this->cronUrl($token))->assertNotFound();
        $this->withHeader('X-Cron-Token', $token)->post($this->cronHeaderUrl())->assertOk();
    }

    public function test_the_header_route_does_not_run_on_a_tenant_host(): void
    {
        $this->makeSite(User::factory()->create());

        $token = CronTokens::tokenFor('prune-uploads');

        $this->withHeader('X-Cron-Token', $token)
            ->post('http://demo.'.Site::baseDomain().'/cron')
            ->assertStatus(405);

        $this->assertDatabaseCount('cron_runs', 0);
    }

    public function test_regenerating_a_token_invalidates_the_old_url(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);

        $oldToken = CronTokens::tokenFor('prune-uploads');

        $this->actingAs($admin)
            ->post(route('admin.settings.cron.regenerate', 'prune-uploads'))
            ->assertRedirect();

        $newToken = CronTokens::tokenFor('prune-uploads');

        $this->assertNotSame($oldToken, $newToken);
        $this->get($this->cronUrl($oldToken))->assertNotFound();
        $this->get($this->cronUrl($newToken))->assertOk();
    }

    public function test_each_task_has_its_own_token(): void
    {
        Storage::fake('public');

        Artisan::command('test:cron-noop', fn () => 0);

        config()->set('cron.tasks.noop', [
            'label' => 'No-op',
            'description' => '',
            'command' => 'test:cron-noop',
        ]);

        $site = $this->makeSite(User::factory()->create());
        $disk = Storage::disk('public');

        $disk->put('sites/'.$site->id.'/old.png', 'image');
        touch($disk->path('sites/'.$site->id.'/old.png'), now()->subDays(2)->timestamp);

        $pruneToken = CronTokens::tokenFor('prune-uploads');
        $noopToken = CronTokens::tokenFor('noop');

        $this->assertNotSame($pruneToken, $noopToken);

        $this->get($this->cronUrl($noopToken))->assertOk();
        $this->assertTrue($disk->exists('sites/'.$site->id.'/old.png'));

        CronTokens::regenerate('noop');

        $this->get($this->cronUrl($pruneToken))->assertOk();
        $this->assertFalse($disk->exists('sites/'.$site->id.'/old.png'));
    }

    public function test_admins_see_one_url_per_task_in_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('admin.settings.edit'));

        $response->assertOk()
            ->assertSee('Maintenance')
            ->assertSee('Prune unused uploads')
            ->assertSee('X-Cron-Token')
            ->assertSee(CronTokens::tokenFor('prune-uploads'));
    }

    public function test_unknown_tasks_cannot_have_tokens_regenerated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.settings.cron.regenerate', 'does-not-exist'))
            ->assertNotFound();

        $this->assertNull(Settings::get('cron_token:does-not-exist'));
    }
}
