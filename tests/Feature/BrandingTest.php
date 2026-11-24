<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Branding;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_clients_cannot_change_branding(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->patch(route('admin.settings.branding.update'), [
            'app_name' => 'Hacked',
        ])->assertForbidden();
    }

    public function test_admin_can_change_the_app_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('admin.settings.branding.update'), [
            'app_name' => 'Acme Sites',
        ])->assertRedirect(route('admin.settings.edit').'#branding');

        $this->assertSame('Acme Sites', Settings::get('app_name'));
        $this->assertSame('Acme Sites', Branding::name());

        $this->post('/logout');
        $this->get('/login')->assertOk()->assertSee('Acme Sites');
    }

    public function test_admin_can_upload_and_remove_a_logo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('admin.settings.branding.update'), [
            'app_name' => 'Acme Sites',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
        ])->assertRedirect();

        $path = Settings::get('app_logo');
        $this->assertNotNull($path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertNotNull(Branding::logoUrl());

        $this->post('/logout');
        $this->get('/login')->assertOk()->assertSee($path)->assertDontSee('>Acme Sites</span>', false);

        $this->actingAs($admin)->patch(route('admin.settings.branding.update'), [
            'app_name' => 'Acme Sites',
            'remove_logo' => 1,
        ])->assertRedirect();

        $this->assertNull(Settings::get('app_logo'));
        Storage::disk('public')->assertMissing($path);
        $this->assertNull(Branding::logoUrl());
    }

    public function test_branding_settings_page_renders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Branding');
    }
}
