<?php

namespace Tests\Feature;

use App\Mail\AdminNewSite;
use App\Mail\AdminNewUser;
use App\Mail\AdminSubscriptionExpired;
use App\Mail\DomainOrderCancelled;
use App\Mail\DomainOrderCompleted;
use App\Mail\InvoiceVoided;
use App\Mail\SiteLive;
use App\Mail\SiteReady;
use App\Mail\SubscriptionExpired;
use App\Mail\SubscriptionPastDue;
use App\Mail\TicketAutoClosed;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Sites\CertificateProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_registration_notifies_admins(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);

        $this->post('/register', [
            'name' => 'New Client',
            'email' => 'new-client@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        Mail::assertQueued(AdminNewUser::class, fn (AdminNewUser $mail) => $mail->hasTo($admin->email));
    }

    public function test_new_site_notifies_admins_and_the_owner(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->post(route('sites.store'), [
            'template' => 'northwind',
            'name' => 'Brand New Site',
            'slug' => 'brand-new-site',
            'contact_email' => '',
        ])->assertRedirect();

        Mail::assertQueued(AdminNewSite::class, fn (AdminNewSite $mail) => $mail->hasTo($admin->email));
        Mail::assertQueued(SiteReady::class, fn (SiteReady $mail) => $mail->hasTo($client->email));
    }

    public function test_completing_a_domain_order_notifies_the_owner(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $order = DomainOrder::factory()->paid()->create([
            'user_id' => $client->id,
            'domain' => 'fresh-domain.test',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.complete', $order))
            ->assertRedirect();

        Mail::assertQueued(DomainOrderCompleted::class, fn (DomainOrderCompleted $mail) => $mail->hasTo($client->email));
    }

    public function test_cancelling_a_domain_order_notifies_the_owner(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $order = DomainOrder::factory()->create([
            'user_id' => $client->id,
            'domain' => 'dropped-domain.test',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.cancel', $order))
            ->assertRedirect();

        Mail::assertQueued(DomainOrderCancelled::class, fn (DomainOrderCancelled $mail) => $mail->hasTo($client->email));
    }

    public function test_custom_domain_becoming_live_notifies_the_owner(): void
    {
        Mail::fake();

        $client = User::factory()->create();
        $site = Site::factory()->for($client)->create([
            'custom_domain' => 'live-demo.test',
            'domain_status' => 'awaiting_tls',
            'domain_verified_at' => now(),
        ]);

        $probe = new class implements CertificateProbe
        {
            public function hasValidCertificate(string $domain): bool
            {
                return $domain === 'live-demo.test';
            }
        };

        $this->app->instance(CertificateProbe::class, $probe);

        $this->artisan('domains:check-tls')->assertExitCode(0);

        Mail::assertQueued(SiteLive::class, fn (SiteLive $mail) => $mail->hasTo($client->email));
    }

    public function test_subscription_entering_grace_notifies_the_owner(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);

        $this->artisan('billing:sync')->assertSuccessful();

        Mail::assertQueued(SubscriptionPastDue::class, fn (SubscriptionPastDue $mail) => $mail->hasTo($user->email));
    }

    public function test_subscription_expiry_notifies_the_owner_and_admins(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDays(10),
        ]);

        $this->artisan('billing:sync')->assertSuccessful();

        Mail::assertQueued(SubscriptionExpired::class, fn (SubscriptionExpired $mail) => $mail->hasTo($user->email));
        Mail::assertQueued(AdminSubscriptionExpired::class, fn (AdminSubscriptionExpired $mail) => $mail->hasTo($admin->email));
    }

    public function test_voiding_a_plan_invoice_notifies_the_owner(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $plan = Plan::factory()->create(['is_default' => false]);

        $invoice = app(BillingService::class)->requestUpgrade($user, $plan);

        $this->assertNotNull($invoice);

        app(BillingService::class)->void($invoice);

        Mail::assertQueued(InvoiceVoided::class, fn (InvoiceVoided $mail) => $mail->hasTo($user->email));
    }

    public function test_auto_closing_a_stale_ticket_notifies_the_owner(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $ticket = Ticket::factory()->for($client)->create(['status' => Ticket::STATUS_ANSWERED]);

        TicketReply::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $admin->id,
            'author_type' => TicketReply::AUTHOR_ADMIN,
            'created_at' => now()->subDays(5),
        ]);

        $this->artisan('tickets:auto-close', ['--days' => 1])->assertExitCode(0);

        Mail::assertQueued(TicketAutoClosed::class, fn (TicketAutoClosed $mail) => $mail->hasTo($client->email));
    }

    public function test_every_notification_email_renders(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $plan->id]);
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'plan_id' => $plan->id]);
        $site = Site::factory()->for($user)->create(['custom_domain' => 'render-demo.test']);
        $order = DomainOrder::factory()->create(['user_id' => $user->id, 'site_id' => $site->id]);
        $ticket = Ticket::factory()->for($user)->create();

        $mailables = [
            new AdminNewUser($user),
            new AdminNewSite($site),
            new SiteReady($site),
            new SiteLive($site),
            new DomainOrderCompleted($order),
            new DomainOrderCancelled($order),
            new SubscriptionPastDue($subscription),
            new AdminSubscriptionExpired($subscription),
            new InvoiceVoided($invoice),
            new TicketAutoClosed($ticket),
        ];

        foreach ($mailables as $mailable) {
            $this->assertStringContainsString('<!DOCTYPE html>', $mailable->render());
        }
    }
}
