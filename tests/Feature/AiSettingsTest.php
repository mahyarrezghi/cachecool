<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\AiClient;
use App\Support\AiSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_save_ai_settings_with_an_encrypted_key(): void
    {
        $this->actingAs($this->admin())
            ->patch(route('admin.settings.ai.update'), [
                'ai_enabled' => '1',
                'ai_base_url' => 'https://api.example.test/v1',
                'ai_model' => 'example-model',
                'ai_api_key' => 'sk-secret-value',
                'ai_timeout' => 45,
            ])
            ->assertRedirect(route('admin.settings.edit').'#ai')
            ->assertSessionHasNoErrors();

        $this->assertSame('1', Settings::get(AiSettings::ENABLED));
        $this->assertSame('https://api.example.test/v1', Settings::get(AiSettings::BASE_URL));
        $this->assertSame('example-model', Settings::get(AiSettings::MODEL));
        $this->assertSame('45', Settings::get(AiSettings::TIMEOUT));

        $stored = Settings::get(AiSettings::API_KEY);

        $this->assertNotSame('sk-secret-value', $stored);
        $this->assertSame('sk-secret-value', Crypt::decryptString($stored));

        $values = app(AiSettings::class)->formValues();

        $this->assertTrue($values['enabled']);
        $this->assertTrue($values['has_key']);
        $this->assertArrayNotHasKey('api_key', $values);
    }

    public function test_saved_key_is_never_sent_back_to_the_browser(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.ai.update'), [
            'ai_enabled' => '1',
            'ai_base_url' => 'https://api.example.test/v1',
            'ai_model' => 'example-model',
            'ai_api_key' => 'sk-secret-value',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('sk-secret-value')
            ->assertSee('A key is saved.');
    }

    public function test_blank_key_keeps_the_saved_key(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.ai.update'), [
            'ai_enabled' => '1',
            'ai_base_url' => 'https://api.example.test/v1',
            'ai_model' => 'example-model',
            'ai_api_key' => 'sk-secret-value',
        ]);

        $this->actingAs($admin)->patch(route('admin.settings.ai.update'), [
            'ai_enabled' => '1',
            'ai_base_url' => 'https://api.example.test/v1',
            'ai_model' => 'example-model',
            'ai_api_key' => '',
        ]);

        $this->assertSame('sk-secret-value', app(AiSettings::class)->apiKey());
    }

    public function test_admin_can_remove_the_saved_key(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.ai.update'), [
            'ai_enabled' => '1',
            'ai_base_url' => 'https://api.example.test/v1',
            'ai_model' => 'example-model',
            'ai_api_key' => 'sk-secret-value',
        ]);

        $this->actingAs($admin)->patch(route('admin.settings.ai.update'), [
            'ai_enabled' => '1',
            'ai_base_url' => 'https://api.example.test/v1',
            'ai_model' => 'example-model',
            'ai_remove_key' => '1',
        ]);

        $this->assertFalse(app(AiSettings::class)->hasApiKey());
    }

    public function test_enabling_requires_a_base_url_and_model(): void
    {
        $this->actingAs($this->admin())
            ->patch(route('admin.settings.ai.update'), [
                'ai_enabled' => '1',
                'ai_base_url' => '',
                'ai_model' => '',
            ])
            ->assertSessionHasErrors('ai_base_url');

        $this->assertSame('0', Settings::get(AiSettings::ENABLED, '0'));
    }

    public function test_non_admin_cannot_change_ai_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch(route('admin.settings.ai.update'), ['ai_enabled' => '1'])
            ->assertForbidden();
    }

    public function test_test_connection_reports_success(): void
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"ok":true}'],
                ]],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->patch(route('admin.settings.ai.update'), [
                'ai_enabled' => '1',
                'ai_base_url' => 'https://api.example.test/v1',
                'ai_model' => 'example-model',
                'ai_api_key' => 'sk-secret-value',
                'ai_test' => '1',
            ])
            ->assertRedirect(route('admin.settings.edit').'#ai')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');
    }

    public function test_test_connection_reports_a_rejected_key(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Unauthorized']], 401),
        ]);

        $this->actingAs($this->admin())
            ->patch(route('admin.settings.ai.update'), [
                'ai_enabled' => '1',
                'ai_base_url' => 'https://api.example.test/v1',
                'ai_model' => 'example-model',
                'ai_api_key' => 'sk-wrong',
                'ai_test' => '1',
            ])
            ->assertRedirect(route('admin.settings.edit').'#ai')
            ->assertSessionHasErrors('ai_base_url');
    }

    public function test_client_is_not_shown_the_saved_key_or_assistant_when_disabled(): void
    {
        Settings::set(AiSettings::ENABLED, '0');

        $this->assertFalse(app(AiClient::class)->isConfigured());
    }
}
