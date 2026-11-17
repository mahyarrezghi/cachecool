<?php

namespace Tests\Feature;

use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class TenantFormTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user): Site
    {
        $this->ensurePaidPlan($user);

        $site = $user->sites()->create([
            'name' => 'Demo Site',
            'slug' => 'demo',
            'template_slug' => 'northwind',
        ]);

        foreach (app(TemplateRepository::class)->pages('northwind') as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['title'],
            ]);
        }

        return $site;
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

        $this->post($this->host(), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'message' => 'Interested.',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact?sent=1');

        $this->assertDatabaseHas('form_submissions', ['site_id' => $site->id, 'page_path' => '/contact']);
        Mail::assertSent(ContactFormMail::class);
    }

    public function test_empty_submission_does_not_claim_success(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->makeSite($user);

        $this->post($this->host(), ['name' => '   ', '_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_invalid_email_is_rejected(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->makeSite($user);

        $this->post($this->host(), [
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

        $this->post($this->host(), ['message' => 'Hello', '_cc_page' => '/\evil.test'])
            ->assertRedirect('/?sent=1');

        $this->post($this->host(), ['message' => 'Hello', '_cc_page' => '/'.str_repeat('a', 300)])
            ->assertRedirect('/?sent=1');

        $this->post($this->host(), ['message' => 'Hello', '_cc_page' => '/../../admin'])
            ->assertRedirect('/?sent=1');
    }

    public function test_oversized_or_too_many_fields_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user);

        $fields = ['message' => str_repeat('a', 21000)];

        $this->post($this->host(), $fields + ['_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);

        $fields = [];

        for ($i = 0; $i < 31; $i++) {
            $fields['field'.$i] = 'value';
        }

        $this->post($this->host(), $fields + ['_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_requests_are_rate_limited_per_site(): void
    {
        $user = User::factory()->create();
        $this->makeSite($user);

        for ($i = 0; $i < 5; $i++) {
            $this->post($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
                ->assertRedirect('/contact?sent=1');
        }

        $this->post($this->host(), ['message' => 'Hello', '_cc_page' => '/contact'])
            ->assertRedirect('/contact');

        $this->assertDatabaseCount('form_submissions', 5);
    }

    public function test_unverified_custom_domains_cannot_post_forms(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->update(['custom_domain' => 'acme.test']);
        $site->forceFill(['domain_verified_at' => null])->save();

        $this->post('http://acme.test/_cc/forms', ['message' => 'Hello'])
            ->assertNotFound();

        $this->assertDatabaseCount('form_submissions', 0);
    }
}
