<?php

namespace Tests\Feature;

use App\Mail\PreviewEmail;
use App\Mail\SiteReady;
use App\Models\Site;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Support\EmailPreview;
use App\Support\EmailTemplates;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminEmailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_view_email_templates(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.emails.index'))
            ->assertOk()
            ->assertSee('Email texts')
            ->assertSee('Website ready')
            ->assertSee('Password reset')
            ->assertSee('New website (admin)');
    }

    public function test_clients_cannot_access_email_templates(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get(route('admin.emails.index'))->assertForbidden();
        $this->actingAs($client)->get(route('admin.emails.preview', 'site-ready'))->assertForbidden();
    }

    public function test_every_template_can_be_selected(): void
    {
        $admin = $this->admin();

        foreach (array_keys(EmailTemplates::all()) as $key) {
            $this->actingAs($admin)
                ->get(route('admin.emails.index', ['template' => $key]))
                ->assertOk()
                ->assertSee(EmailTemplates::find($key)['label']);
        }
    }

    public function test_empty_template_query_falls_back_to_the_first_template(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/emails?template=')
            ->assertOk()
            ->assertSee(EmailTemplates::find('site-ready')['label']);
    }

    public function test_template_query_accepts_labels_and_positions(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.emails.index', ['template' => 'Website ready']))
            ->assertOk()
            ->assertSee('Website ready');

        $this->actingAs($admin)
            ->get(route('admin.emails.index', ['template' => '0']))
            ->assertOk()
            ->assertSee(EmailTemplates::find('site-ready')['label']);

        $this->actingAs($admin)
            ->get(route('admin.emails.index', ['template' => '1']))
            ->assertOk()
            ->assertSee(EmailTemplates::find('site-live')['label']);
    }

    public function test_sidebar_links_use_template_keys(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.emails.index'))
            ->assertOk()
            ->assertSee('template=verify-account', false)
            ->assertSee('template=reset-password', false)
            ->assertSee('template=admin-new-site', false);
    }

    public function test_unknown_template_redirects_to_the_first_template(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.emails.index', ['template' => 'missing']))
            ->assertRedirect(route('admin.emails.index'))
            ->assertSessionHas('status', 'That email template was not found. Showing the first one.');

        $this->actingAs($admin)->get(route('admin.emails.preview', 'missing'))->assertNotFound();
    }

    public function test_admin_can_update_copy_and_subject(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.emails.update', 'site-ready'), [
            'fields' => [
                'subject' => 'Welcome to :site_name',
                'heading' => 'Your new site is live',
                'body' => 'Hello from :site_name.',
                'button' => 'Open your site',
            ],
        ])->assertRedirect(route('admin.emails.index', ['template' => 'site-ready']));

        $site = Site::factory()->for(User::factory())->create(['name' => 'Acme Studio']);
        $mail = new SiteReady($site);

        $this->assertSame('Welcome to Acme Studio', $mail->envelope()->subject);

        $html = $mail->render();

        $this->assertStringContainsString('Your new site is live', $html);
        $this->assertStringContainsString('Hello from Acme Studio.', $html);
        $this->assertStringContainsString('Open your site', $html);
    }

    public function test_subject_rejects_line_breaks(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.emails.update', 'site-ready'), [
            'fields' => [
                'subject' => "Bad\nsubject",
                'heading' => 'Heading',
                'body' => 'Body',
                'button' => 'Button',
            ],
        ])->assertSessionHasErrors('fields.subject');

        $this->assertNull(Settings::get('email.site-ready.subject'));
    }

    public function test_reset_restores_defaults(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.emails.update', 'site-ready'), [
            'fields' => [
                'subject' => 'Custom subject',
                'heading' => 'Custom heading',
                'body' => 'Custom body',
                'button' => 'Custom button',
            ],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.emails.reset', 'site-ready'))
            ->assertRedirect(route('admin.emails.index', ['template' => 'site-ready']));

        $this->assertSame('Your website :site_name is ready', EmailTemplates::text('site-ready', 'subject'));
        $this->assertSame('Your website is ready', EmailTemplates::text('site-ready', 'heading'));
        $this->assertNull(Settings::get('email.site-ready.heading'));
    }

    public function test_preview_uses_unsaved_values(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.emails.preview', 'site-ready'), [
            'fields' => [
                'subject' => 'Draft subject',
                'heading' => 'Draft heading',
                'body' => 'Draft body text',
                'button' => 'Draft button',
            ],
        ])->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertSee('Draft heading')
            ->assertSee('Draft body text')
            ->assertSee('Draft button');

        $this->assertNull(Settings::get('email.site-ready.heading'));
    }

    public function test_admin_can_send_a_test_email(): void
    {
        Mail::fake();

        $admin = $this->admin();

        $this->actingAs($admin)->postJson(route('admin.emails.test', 'site-ready'), [
            'fields' => [
                'subject' => 'Test subject',
                'heading' => 'Test heading',
                'body' => 'Test body',
                'button' => 'Test button',
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'Test email sent to '.$admin->email.'.');

        Mail::assertSent(PreviewEmail::class, function (PreviewEmail $mail) use ($admin): bool {
            return $mail->hasTo($admin->email)
                && $mail->emailSubject === 'Test subject'
                && str_contains($mail->bodyHtml, 'Test heading');
        });
    }

    public function test_account_emails_use_edited_text(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.emails.update', 'verify-account'), [
            'fields' => [
                'subject' => 'Confirm your email',
                'heading' => 'Confirm your address',
                'body' => 'Tap the button below.',
                'button' => 'Confirm email',
                'footer' => 'Ignore this if it was not you.',
            ],
        ])->assertRedirect(route('admin.emails.index', ['template' => 'verify-account']));

        $user = User::factory()->create();

        $mail = (new VerifyEmail)->toMail($user);

        $this->assertSame('Confirm your email', $mail->subject);
        $this->assertSame('mail.verify-account', $mail->view);

        $html = view('mail.verify-account', [
            'user' => $user,
            'url' => 'https://example.test/verify',
        ])->render();

        $this->assertStringContainsString('Confirm your address', $html);
        $this->assertStringContainsString('Tap the button below.', $html);
        $this->assertStringContainsString('Confirm email', $html);
        $this->assertStringContainsString('Ignore this if it was not you.', $html);
    }

    public function test_every_template_preview_renders(): void
    {
        foreach (array_keys(EmailTemplates::all()) as $key) {
            $this->assertStringContainsString('<!DOCTYPE html>', EmailPreview::render($key), $key);
        }
    }
}
