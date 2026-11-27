<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Concerns\PostsTenantForms;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    use GrantsPaidPlan, PostsTenantForms, RefreshDatabase;

    private function makeSite(): Site
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(['slug' => 'demo']);
    }

    private function submitForm(): void
    {
        $this->postTenantForm('http://demo.'.Site::baseDomain().'/_cc/forms', ['message' => 'Hello'])
            ->assertRedirect();
    }

    public function test_forwarded_ip_is_ignored_from_an_untrusted_client(): void
    {
        $site = $this->makeSite();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Forwarded-For', '198.51.100.7');

        $this->submitForm();

        $this->assertDatabaseHas('form_submissions', [
            'site_id' => $site->id,
            'ip' => '203.0.113.10',
        ]);
    }

    public function test_forwarded_ip_is_honoured_from_a_trusted_proxy(): void
    {
        $site = $this->makeSite();

        $this->withServerVariables(['REMOTE_ADDR' => '172.16.0.5'])
            ->withHeader('X-Forwarded-For', '198.51.100.7');

        $this->submitForm();

        $this->assertDatabaseHas('form_submissions', [
            'site_id' => $site->id,
            'ip' => '198.51.100.7',
        ]);
    }
}
