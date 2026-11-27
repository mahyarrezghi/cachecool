<?php

namespace Tests\Feature;

use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Concerns\PostsTenantForms;
use Tests\TestCase;

class TenantFormTest extends TestCase
{
    use GrantsPaidPlan, PostsTenantForms, RefreshDatabase;

    private function makeSite(User $user, string $template = 'northwind'): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages($template)->create([
            'name' => 'Demo Site',
            'slug' => 'demo',
            'contact_email' => 'owner@example.com',
            'contact_email_verified_at' => now(),
        ]);
    }

    private function host(): string
    {
        return 'http://demo.'.Site::baseDomain().'/_cc/forms';
    }

    public function test_valid_submission_is_stored_and_redirects_to_success(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->postTenantForm($this->host(), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'message' => 'Interested.',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact?sent=1');

        $this->assertDatabaseHas('form_submissions', ['site_id' => $site->id, 'page_path' => '/contact']);
        Mail::assertQueued(ContactFormMail::class);
    }

    public function test_empty_submission_does_not_claim_success(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->makeSite($user);

        $this->postTenantForm($this->host(), ['name' => '   ', '_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_invalid_email_is_rejected(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->makeSite($user);

        $this->postTenantForm($this->host(), [
            'email' => 'not-an-email',
            'message' => 'Hello',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_page_path_cannot_be_used_for_open_redirects_or_floods(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user);

        $this->postTenantForm($this->host(), ['message' => 'Hello', '_cc_page' => '/\evil.test'])
            ->assertRedirect('/?sent=1');

        $this->postTenantForm($this->host(), ['message' => 'Hello', '_cc_page' => '/'.str_repeat('a', 300)])
            ->assertRedirect('/?sent=1');

        $this->postTenantForm($this->host(), ['message' => 'Hello', '_cc_page' => '/../../admin'])
            ->assertRedirect('/?sent=1');
    }

    public function test_oversized_or_too_many_fields_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user);

        $fields = ['message' => str_repeat('a', 21000)];

        $this->postTenantForm($this->host(), $fields + ['_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);

        $fields = [];

        for ($i = 0; $i < 31; $i++) {
            $fields['field'.$i] = 'value';
        }

        $this->postTenantForm($this->host(), $fields + ['_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_cross_site_posts_are_rejected(): void
    {
        $this->makeSite(User::factory()->create());

        $this->withHeader('Origin', 'https://evil.test')
            ->post($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
            ->assertForbidden();

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_posts_without_an_origin_or_referer_are_rejected(): void
    {
        $this->makeSite(User::factory()->create());

        $this->post($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
            ->assertForbidden();

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_referer_is_accepted_when_origin_is_missing(): void
    {
        $this->makeSite(User::factory()->create());

        $this->withHeader('Referer', 'http://demo.'.Site::baseDomain().'/contact')
            ->post($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
            ->assertRedirect('/contact?sent=1');

        $this->assertDatabaseCount('form_submissions', 1);
    }

    public function test_requests_are_rate_limited_per_site(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postTenantForm($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
                ->assertRedirect('/contact?sent=1');
        }

        $this->postTenantForm($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 5);
    }

    public function test_unverified_custom_domains_cannot_post_forms(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->update(['custom_domain' => 'acme.test']);
        $site->forceFill(['domain_verified_at' => null])->save();

        $this->postTenantForm('http://acme.test/_cc/forms', ['message' => 'Hello'])
            ->assertNotFound();

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_submission_redirect_identifies_the_submitted_form(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->postTenantForm($this->host(), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'message' => 'Hello',
            '_cc_page' => '/contact',
            '_cc_form' => 'contact',
        ])->assertRedirect('/contact?sent=1&form=contact');

        $submission = $site->submissions()->first();

        $this->assertNotNull($submission);
        $this->assertArrayNotHasKey('_cc_form', $submission->data);
    }

    public function test_success_targets_the_submitted_form_on_multi_form_pages(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user, 'charity');

        $this->get('http://demo.'.Site::baseDomain().'/?sent=1&form=vf')
            ->assertOk()
            ->assertSee('Or enter your own amount', false)
            ->assertDontSee('Where are you based?', false)
            ->assertSee('Thanks! Your message has been sent.', false);

        $this->get('http://demo.'.Site::baseDomain().'/?sent=1&form=df')
            ->assertOk()
            ->assertSee('email you about your gift', false)
            ->assertDontSee('Or enter your own amount', false)
            ->assertSee('Where are you based?', false);
    }

    public function test_donation_submission_stores_contact_and_amount(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user, 'charity');

        $this->postTenantForm($this->host(), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'amount' => '25',
            'frequency' => 'monthly',
            'gift_aid' => 'yes',
            '_cc_page' => '/',
            '_cc_form' => 'df',
        ])->assertRedirect('/?sent=1&form=df');

        $submission = $site->submissions()->first();

        $this->assertNotNull($submission);
        $this->assertSame('Jane Doe', $submission->data['name']);
        $this->assertSame('jane@example.com', $submission->data['email']);
        $this->assertSame('25', $submission->data['amount']);
        $this->assertSame('monthly', $submission->data['frequency']);
        $this->assertSame('yes', $submission->data['gift_aid']);
    }

    public function test_ignored_widget_forms_are_not_wired(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user, 'plumber');

        $this->get('http://demo.'.Site::baseDomain().'/')
            ->assertOk()
            ->assertSee('data-cc-form-ignore', false)
            ->assertDontSee('name="_cc_hp"', false)
            ->assertDontSee('data-cc-form="1"', false);
    }

    public function test_inbox_flags_submissions_without_contact_details(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $site->submissions()->create([
            'page_path' => '/',
            'data' => ['message' => 'No contact details here'],
            'ip' => '127.0.0.1',
        ]);

        $this->actingAs($user)
            ->get(route('sites.submissions.index', $site))
            ->assertOk()
            ->assertSee('No contact details');
    }
}
