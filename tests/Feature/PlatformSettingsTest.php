<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_update_platform_settings(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.platform.update'), [
            'default_storage_mb' => 400,
            'default_ticket_storage_mb' => 80,
            'default_max_open_tickets' => 9,
            'max_upload_kb' => 2048,
            'image_optimize' => '1',
            'image_max_dimension' => 1800,
            'image_quality' => 75,
            'image_optimize_min_kb' => 120,
            'upload_prune_grace_hours' => 12,
        ])->assertRedirect(route('admin.settings.edit').'#platform');

        $this->assertSame('400', Settings::get('default_storage_mb'));
        $this->assertSame('80', Settings::get('default_ticket_storage_mb'));
        $this->assertSame('9', Settings::get('default_max_open_tickets'));
        $this->assertSame('2048', Settings::get('max_upload_kb'));
        $this->assertSame('1', Settings::get('image_optimize'));
        $this->assertSame('1800', Settings::get('image_max_dimension'));
        $this->assertSame('75', Settings::get('image_quality'));
        $this->assertSame('120', Settings::get('image_optimize_min_kb'));
        $this->assertSame('12', Settings::get('upload_prune_grace_hours'));
    }

    public function test_admin_can_update_domain_settings(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.domains.update'), [
            'domains_list_url' => 'https://registrar.example/list/',
            'domains_markup' => 1.5,
            'domains_timeout' => 20,
            'domains_search_ttl' => 120,
            'domains_user_agent' => 'Cachecool/2.0',
            'site_server_ip' => '203.0.113.10, 2001:db8::10',
            'domain_nameservers' => "NS1.Example.COM.\nns2.example.com",
            'tls_probe_host' => 'traefik',
            'tls_probe_port' => 8443,
        ])->assertRedirect(route('admin.settings.edit').'#domains');

        $this->assertSame('203.0.113.10,2001:db8::10', Settings::get('site_server_ip'));
        $this->assertSame(['ns1.example.com', 'ns2.example.com'], Site::nameservers());
        $this->assertSame(['203.0.113.10', '2001:db8::10'], Site::serverIps());
        $this->assertSame('https://registrar.example/list/', Settings::get('domains_list_url'));
        $this->assertSame('1.5', Settings::get('domains_markup'));
        $this->assertSame('20', Settings::get('domains_timeout'));
        $this->assertSame('120', Settings::get('domains_search_ttl'));
        $this->assertSame('Cachecool/2.0', Settings::get('domains_user_agent'));
        $this->assertSame('traefik', Settings::get('tls_probe_host'));
        $this->assertSame('8443', Settings::get('tls_probe_port'));
    }

    public function test_billing_currency_controls_display_currency(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.billing.update'), [
            'billing_currency' => 'usd',
            'billing_grace_days' => 7,
            'billing_reminder_days' => 3,
            'billing_renewal_lead_days' => 14,
        ])->assertRedirect(route('admin.settings.edit').'#billing');

        $this->assertSame('USD', Format::currency());
        $this->assertSame('$10.00', Format::money(1000));
    }

    public function test_client_cannot_update_platform_or_domain_settings(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->patch(route('admin.settings.platform.update'), [])->assertForbidden();
        $this->actingAs($client)->patch(route('admin.settings.domains.update'), [])->assertForbidden();
    }

    public function test_invalid_server_ip_is_rejected(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.domains.update'), [
            'domains_list_url' => 'https://registrar.example/list/',
            'domains_markup' => 1.5,
            'domains_timeout' => 20,
            'domains_search_ttl' => 120,
            'site_server_ip' => 'not-an-ip',
            'tls_probe_port' => 443,
        ])->assertSessionHasErrors('site_server_ip');

        $this->assertNull(Settings::get('domains_list_url'));
    }
}
