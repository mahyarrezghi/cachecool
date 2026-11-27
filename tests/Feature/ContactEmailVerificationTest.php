<?php

namespace Tests\Feature;

use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Mail\VerifyContactEmail;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Concerns\PostsTenantForms;
use Tests\TestCase;

class ContactEmailVerificationTest extends TestCase
{
    use GrantsPaidPlan, PostsTenantForms, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Contact Site',
            'slug' => 'contact-site',
            'contact_email' => 'owner@example.com',
        ], $attributes));
    }

    private function formUrl(Site $site): string
    {
        return 'http://'.$site->slug.'.'.Site::baseDomain().'/_cc/forms';
    }

    public function test_unverified_contact_email_stores_submission_without_sending_email(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->postTenantForm($this->formUrl($site), [
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'message' => 'Hello',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact?sent=1');

        $this->assertDatabaseHas('form_submissions', ['site_id' => $site->id]);
        Mail::assertNothingQueued();
    }

    public function test_verified_contact_email_receives_notifications(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user, ['contact_email_verified_at' => now()]);

        $this->postTenantForm($this->formUrl($site), [
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'message' => 'Hello',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact?sent=1');

        Mail::assertQueued(ContactFormMail::class, fn ($mail) => $mail->hasTo('owner@example.com'));
    }

    public function test_changing_contact_email_resets_verification_and_sends_a_link(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user, ['contact_email_verified_at' => now()]);

        $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => $site->name,
            'slug' => $site->slug,
            'contact_email' => 'new@example.com',
        ])->assertRedirect();

        $this->assertNull($site->fresh()->contact_email_verified_at);
        Mail::assertQueued(VerifyContactEmail::class, fn ($mail) => $mail->hasTo('new@example.com'));
    }

    public function test_signed_link_verifies_the_contact_email(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $url = URL::temporarySignedRoute('sites.contact-email.verify', now()->addDay(), [
            'site' => $site->uuid,
            'email' => hash('sha256', strtolower($site->contact_email)),
        ]);

        $this->get($url)->assertRedirect();

        $this->assertNotNull($site->fresh()->contact_email_verified_at);
    }

    public function test_resend_endpoint_sends_a_verification_email(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->post(route('sites.contact-email.resend', $site))
            ->assertRedirect();

        Mail::assertQueued(VerifyContactEmail::class, fn ($mail) => $mail->hasTo('owner@example.com'));
    }
}
