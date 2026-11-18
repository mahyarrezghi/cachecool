<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_render_with_platform_details(): void
    {
        Settings::set('legal_company_name', 'Acme Legal Ltd');
        Settings::set('legal_contact_email', 'legal@example.com');

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Terms of Service')
            ->assertSee('Acme Legal Ltd')
            ->assertSee('legal@example.com');

        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('Privacy Policy');

        $this->get(route('legal.cookies'))
            ->assertOk()
            ->assertSee('Cookie Policy');
    }

    public function test_terms_acceptance_is_disabled_until_a_version_is_set(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    }

    public function test_registration_requires_acceptance_when_a_terms_version_is_set(): void
    {
        Settings::set('legal_terms_version', '2027-01-01');

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('accept_terms');

        $this->assertGuest();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'accept_terms' => '1',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertSame('2027-01-01', $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);
    }

    public function test_unaccepted_users_are_redirected_to_the_acceptance_page(): void
    {
        Settings::set('legal_terms_version', '2027-01-01');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('terms.accept'));

        $this->actingAs($user)
            ->get(route('terms.accept'))
            ->assertOk()
            ->assertSee('Review and accept the terms');

        $this->actingAs($user)
            ->post(route('terms.accept.store'), ['accept_terms' => '1'])
            ->assertRedirect(route('dashboard'));

        $user->refresh();

        $this->assertSame('2027-01-01', $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_users_who_accepted_the_current_version_are_not_prompted_again(): void
    {
        Settings::set('legal_terms_version', '2027-01-01');

        $user = User::factory()->create([
            'terms_accepted_at' => now(),
            'terms_version' => '2027-01-01',
        ]);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_admins_can_edit_legal_page_content(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.legal.update'), [
                'legal_terms_version' => '',
                'legal_terms_content' => '# Custom Terms\n\nHello **world**. <script>alert(1)</script>',
                'legal_privacy_content' => '# Custom Privacy\n\nWe respect your data.',
                'legal_cookies_content' => '# Custom Cookies\n\nOnly essential cookies.',
                'retention_form_submissions_days' => 365,
                'retention_closed_tickets_days' => 730,
                'retention_activity_logs_days' => 365,
                'retention_cron_runs_days' => 90,
                'retention_failed_jobs_days' => 30,
            ])
            ->assertRedirect(route('admin.settings.edit').'#legal');

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Custom Terms')
            ->assertSee('Hello')
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->get(route('legal.privacy'))->assertOk()->assertSee('Custom Privacy');
        $this->get(route('legal.cookies'))->assertOk()->assertSee('Custom Cookies');
    }

    public function test_admins_can_save_legal_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.settings.legal.update'), [
                'legal_terms_version' => '2027-01-01',
                'legal_effective_date' => '1 January 2027',
                'legal_contact_email' => 'legal@example.com',
                'legal_jurisdiction' => 'England and Wales',
                'legal_company_name' => 'Acme Legal Ltd',
                'retention_form_submissions_days' => 365,
                'retention_closed_tickets_days' => 730,
                'retention_activity_logs_days' => 365,
                'retention_cron_runs_days' => 90,
                'retention_failed_jobs_days' => 30,
            ])
            ->assertRedirect(route('admin.settings.edit').'#legal');

        $this->assertSame('2027-01-01', Settings::get('legal_terms_version'));
        $this->assertSame('England and Wales', Settings::get('legal_jurisdiction'));
    }
}
