<?php

namespace Tests\Feature;

use App\Mail\InvoicePaid;
use App\Mail\NewInvoiceRequested;
use App\Mail\SubscriptionExpired;
use App\Mail\SubscriptionReminder;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private function makeSite(User $user, string $slug, array $attributes = []): Site
    {
        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Site '.$slug,
            'slug' => $slug,
        ], $attributes));
    }

    private function paid(User $user, ?Plan $plan = null, ?string $endsAt = null): Subscription
    {
        $plan ??= Plan::query()->where('slug', 'pro')->firstOrFail();

        return Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'ends_at' => $endsAt ? Carbon::parse($endsAt) : now()->addMonth(),
        ]);
    }

    private function host(string $slug): string
    {
        return 'http://'.$slug.'.'.Site::baseDomain().'/';
    }

    private function paymentMethods(array $enabled): void
    {
        Settings::set('payment_methods', json_encode(array_merge([
            'manual' => false,
            'sandbox' => false,
        ], $enabled)));
    }

    public function test_registration_creates_a_free_subscription(): void
    {
        $this->post('/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'new@example.com')->firstOrFail();

        $this->assertNotNull($user->subscription);
        $this->assertSame('free', $user->subscription->plan->slug);
        $this->assertNull($user->subscription->ends_at);
    }

    public function test_free_plan_limits_the_number_of_websites(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/sites', [
            'template' => 'northwind',
            'name' => 'First',
            'slug' => 'first',
        ])->assertRedirect();

        $this->assertSame(1, $user->sites()->count());

        $this->actingAs($user)->post('/sites', [
            'template' => 'northwind',
            'name' => 'Second',
            'slug' => 'second',
        ])->assertSessionHasErrors('plan');

        $this->assertSame(1, $user->sites()->count());
    }

    public function test_site_settings_page_shows_the_custom_domain_upgrade_notice(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, 'notice-site');

        $this->actingAs($user)
            ->get(route('sites.show', $site))
            ->assertOk()
            ->assertSee('Custom domains are available on paid plans');
    }

    public function test_free_plan_does_not_allow_custom_domains(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, 'free-site');

        $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => $site->name,
            'slug' => $site->slug,
            'custom_domain' => 'example.com',
        ])->assertSessionHasErrors('custom_domain');

        $this->assertNull($site->fresh()->custom_domain);
    }

    public function test_paid_plan_allows_more_websites_and_custom_domains(): void
    {
        $user = User::factory()->create();
        $this->paid($user);

        $this->makeSite($user, 'paid-one');
        $site = $this->makeSite($user, 'paid-two');

        $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => $site->name,
            'slug' => $site->slug,
            'custom_domain' => 'paid.example.com',
        ])->assertSessionHasNoErrors();

        $this->assertSame('paid.example.com', $site->fresh()->custom_domain);

        $this->actingAs($user)->post('/sites', [
            'template' => 'northwind',
            'name' => 'Third',
            'slug' => 'third',
        ])->assertSessionHasNoErrors();

        $this->assertSame(3, $user->sites()->count());
    }

    public function test_expired_plan_falls_back_to_free_limits_after_grace(): void
    {
        $user = User::factory()->create();
        $this->paid($user, null, '-10 days');

        $first = $this->makeSite($user, 'oldest');
        $this->makeSite($user, 'second');

        $first->forceFill(['custom_domain' => 'oldest.test', 'domain_verified_at' => now()])->save();

        $this->get($this->host('oldest'))->assertOk();
        $this->get($this->host('second'))->assertStatus(503);
        $this->get('http://oldest.test/')->assertStatus(503);
    }

    public function test_paid_features_continue_during_the_grace_period(): void
    {
        $user = User::factory()->create();
        $this->paid($user, null, '-2 days');

        $first = $this->makeSite($user, 'grace-one');
        $this->makeSite($user, 'grace-two');

        $first->forceFill(['custom_domain' => 'grace.test', 'domain_verified_at' => now()])->save();

        $this->get($this->host('grace-one'))->assertOk();
        $this->get($this->host('grace-two'))->assertOk();
        $this->get('http://grace.test/')->assertOk();
    }

    public function test_customer_can_request_an_upgrade_invoice(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertRedirect(route('billing.checkout.show', Invoice::query()->where('user_id', $user->id)->firstOrFail()));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('pending', $invoice->status);
        $this->assertSame($pro->price_cents, $invoice->amount_cents);
        $this->assertSame('free', app(PlanAccess::class)->effectivePlan($user->fresh())->slug);
        Mail::assertQueued(NewInvoiceRequested::class, fn ($mail) => $mail->hasTo($admin->email));
    }

    public function test_multiple_enabled_payment_methods_show_checkout_choice(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paymentMethods(['manual' => true, 'sandbox' => true]);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertRedirect(route('billing.checkout.show', Invoice::query()->where('user_id', $user->id)->firstOrFail()));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->get(route('billing.checkout.show', $invoice))
            ->assertOk()
            ->assertSee('Manual invoice')
            ->assertSee('Sandbox');
    }

    public function test_sandbox_payment_activates_the_plan(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paymentMethods(['sandbox' => true]);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertRedirect(route('billing.checkout.show', Invoice::query()->where('user_id', $user->id)->firstOrFail()));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->get(route('billing.sandbox.show', $invoice))
            ->assertOk()
            ->assertSee('Sandbox checkout');

        $this->actingAs($user)
            ->post(route('billing.sandbox.pay', $invoice), ['outcome' => 'success'])
            ->assertRedirect(route('billing.index'));

        $invoice->refresh();
        $subscription = $user->fresh()->subscription;

        $this->assertSame('paid', $invoice->status);
        $this->assertSame(SandboxGateway::KEY, $invoice->method);
        $this->assertStringStartsWith('SBX-', $invoice->reference);
        $this->assertSame($pro->id, $subscription->plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertSame(SandboxGateway::KEY, $subscription->provider);
        $this->assertSame($invoice->reference, $subscription->provider_ref);
        Mail::assertQueued(InvoicePaid::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_failed_sandbox_payment_keeps_the_invoice_pending(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paymentMethods(['sandbox' => true]);

        $this->actingAs($user)->post(route('billing.subscribe', $pro));
        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.sandbox.pay', $invoice), ['outcome' => 'failure'])
            ->assertSessionHasErrors('sandbox');

        $this->assertSame('pending', $invoice->fresh()->status);
        $this->assertSame('free', app(PlanAccess::class)->effectivePlan($user->fresh())->slug);
    }

    public function test_subscription_requires_an_enabled_payment_method(): void
    {
        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paymentMethods([]);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertSessionHasErrors('method');

        $this->assertSame(0, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_disabled_sandbox_checkout_is_not_available(): void
    {
        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paymentMethods(['manual' => true]);

        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'status' => 'pending',
        ]);

        $this->actingAs($user)->get(route('billing.sandbox.show', $invoice))->assertNotFound();
        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => SandboxGateway::KEY])
            ->assertSessionHasErrors('method');

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    public function test_sandbox_invoice_is_private_to_its_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paymentMethods(['sandbox' => true]);

        $invoice = Invoice::factory()->create([
            'user_id' => $owner->id,
            'plan_id' => $pro->id,
            'status' => 'pending',
        ]);

        $this->actingAs($owner)->get(route('billing.sandbox.show', $invoice))->assertOk();
        $this->actingAs($other)->get(route('billing.sandbox.show', $invoice))->assertForbidden();
    }

    public function test_cancel_at_period_end_keeps_access_until_the_period_ends(): void
    {
        $user = User::factory()->create();
        $subscription = $this->paid($user, null, '+1 day');

        $this->actingAs($user)->post(route('billing.cancel'))->assertRedirect();
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);

        $this->artisan('billing:sync')->assertSuccessful();
        $this->assertSame('pro', $subscription->fresh()->plan->slug);

        $subscription->update(['ends_at' => now()->subDay()]);
        $this->artisan('billing:sync')->assertSuccessful();

        $subscription = $subscription->fresh();
        $this->assertSame('free', $subscription->plan->slug);
        $this->assertNull($subscription->ends_at);
    }

    public function test_customer_can_resume_a_plan_cancelled_at_period_end(): void
    {
        $user = User::factory()->create();
        $subscription = $this->paid($user);

        $this->actingAs($user)->post(route('billing.cancel'))->assertRedirect();
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);

        $this->actingAs($user)->post(route('billing.resume'))->assertRedirect();
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);

        $this->actingAs(User::factory()->create())
            ->post(route('billing.resume'))
            ->assertRedirect();
    }

    public function test_sync_reminds_once_before_expiry(): void
    {
        Mail::fake();
        Settings::set('billing_reminder_days', '3');

        $user = User::factory()->create();
        $subscription = $this->paid($user, null, '+2 days');

        $this->artisan('billing:sync')->assertSuccessful();
        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertNotNull($subscription->fresh()->reminded_at);
        Mail::assertQueued(SubscriptionReminder::class, 1);
    }

    public function test_sync_expires_plans_after_grace_and_clears_static_cache(): void
    {
        $user = User::factory()->create();
        $subscription = $this->paid($user, null, '-10 days');
        $site = $this->makeSite($user, 'expired-site');
        $site->forceFill(['custom_domain' => 'expired.test', 'domain_verified_at' => now()])->save();

        $this->get($this->host('expired-site'))->assertOk();

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertSame('expired', $subscription->fresh()->status);
        $this->get('http://expired.test/')->assertStatus(503);
    }

    public function test_sync_does_not_repeat_expiry_emails(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->paid($user, null, '-10 days');

        $this->artisan('billing:sync')->assertSuccessful();
        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertSame(1, Mail::queued(SubscriptionExpired::class)->count());
    }

    public function test_customer_can_request_a_yearly_invoice(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro), ['interval' => 'year'])
            ->assertRedirect(route('billing.checkout.show', Invoice::query()->where('user_id', $user->id)->firstOrFail()));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('year', $invoice->interval);
        $this->assertSame($pro->yearly_price_cents, $invoice->amount_cents);
        $this->assertTrue($invoice->period_end->greaterThan(now()->addMonths(11)));
    }

    public function test_switching_interval_reuses_the_pending_invoice(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)->post(route('billing.subscribe', $pro), ['interval' => 'month']);
        $monthly = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)->post(route('billing.subscribe', $pro), ['interval' => 'year']);

        $this->assertSame(1, Invoice::query()->where('user_id', $user->id)->count());
        $invoice = $monthly->fresh();
        $this->assertSame('year', $invoice->interval);
        $this->assertSame($pro->yearly_price_cents, $invoice->amount_cents);
    }

    public function test_yearly_billing_is_rejected_when_the_plan_has_no_yearly_price(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create(['yearly_price_cents' => null]);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $plan), ['interval' => 'year'])
            ->assertSessionHasErrors('interval');

        $this->assertSame(0, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_yearly_only_plan_rejects_monthly_billing(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->yearlyOnly()->create();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $plan), ['interval' => 'month'])
            ->assertSessionHasErrors('interval');

        $this->assertSame(0, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_plan_reports_yearly_savings_only_when_cheaper(): void
    {
        $plan = Plan::factory()->create(['price_cents' => 1000, 'yearly_price_cents' => 10000]);

        $this->assertSame(17, $plan->yearlySavingPercent());

        $plan->update(['yearly_price_cents' => 12000]);
        $this->assertNull($plan->yearlySavingPercent());

        $plan->update(['yearly_only' => true, 'yearly_price_cents' => 10000]);
        $this->assertNull($plan->yearlySavingPercent());
    }

    public function test_yearly_only_plan_defaults_to_yearly_billing(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $plan = Plan::factory()->yearlyOnly()->create();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $plan))
            ->assertRedirect(route('billing.checkout.show', Invoice::query()->where('user_id', $user->id)->firstOrFail()));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('year', $invoice->interval);
        $this->assertSame($plan->yearly_price_cents, $invoice->amount_cents);
    }

    public function test_invoices_are_private_to_their_owner_and_admins(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $invoice = Invoice::factory()->create([
            'user_id' => $owner->id,
            'plan_id' => Plan::query()->where('slug', 'pro')->value('id'),
        ]);

        $this->actingAs($owner)->get(route('billing.invoices.show', $invoice))->assertOk();
        $this->actingAs($admin)->get(route('billing.invoices.show', $invoice))->assertOk();
        $this->actingAs($other)->get(route('billing.invoices.show', $invoice))->assertForbidden();
    }

    public function test_billing_and_pricing_pages_render(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/billing')->assertOk()->assertSee('Free')->assertSee('&copy; '.now()->year, false);
        $this->get('/pricing')->assertOk()->assertSee('Pro')->assertSee('€120.00/yr')->assertSee('Best for most')->assertSee('save 17%');
    }

    public function test_gateway_requiring_billing_details_blocks_checkout_until_saved(): void
    {
        config(['payments.requirements.sandbox' => ['billing' => true, 'blocked_countries' => []]]);
        $this->paymentMethods(['sandbox' => true]);

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertRedirect(route('billing.details.edit'));

        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => SandboxGateway::KEY])
            ->assertSessionHasErrors('method');

        $this->assertSame('pending', $invoice->fresh()->status);

        $this->actingAs($user)->patch(route('billing.details.update'), [
            'billing_name' => 'Ada Lovelace',
            'billing_address_line1' => '1 Main St',
            'billing_city' => 'Berlin',
            'billing_postal_code' => '10115',
            'billing_country' => 'DE',
        ])->assertRedirect(route('billing.index'));

        $this->assertSame('DE', $user->fresh()->billing_country);

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => SandboxGateway::KEY])
            ->assertRedirect(route('billing.sandbox.show', $invoice));
    }

    public function test_checkout_prompts_for_billing_details_when_a_gateway_requires_them(): void
    {
        config(['payments.requirements.sandbox' => ['billing' => true, 'blocked_countries' => []]]);
        $this->paymentMethods(['sandbox' => true]);

        $user = User::factory()->create();
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => Plan::query()->where('slug', 'pro')->value('id'),
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('billing.checkout.show', $invoice))
            ->assertOk()
            ->assertSee('Add your billing details');

        $this->actingAs($user)
            ->get(route('billing.details.edit'))
            ->assertOk()
            ->assertSee('Billing details');
    }

    public function test_gateway_is_hidden_for_a_blocked_country(): void
    {
        config(['payments.requirements.sandbox' => ['billing' => false, 'blocked_countries' => ['US']]]);
        $this->paymentMethods(['sandbox' => true]);

        $user = User::factory()->withBillingDetails()->create(['billing_country' => 'US']);
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertSessionHasErrors('method');

        $this->assertSame(0, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_billing_details_require_a_valid_country(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('billing.details.update'), [
            'billing_name' => 'Ada Lovelace',
            'billing_address_line1' => '1 Main St',
            'billing_city' => 'Berlin',
            'billing_postal_code' => '10115',
            'billing_country' => 'ZZ',
        ])->assertSessionHasErrors('billing_country');

        $this->assertNull($user->fresh()->billing_name);
    }

    public function test_paid_invoice_snapshots_billing_details(): void
    {
        Mail::fake();

        $user = User::factory()->withBillingDetails()->create(['billing_country' => 'FR']);
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'status' => 'pending',
        ]);

        $this->assertTrue(app(BillingService::class)->markPaid($invoice, 'REF-1', SandboxGateway::KEY));

        $invoice->refresh();

        $this->assertSame($user->billing_name, $invoice->billing_name);
        $this->assertSame($user->billing_address_line1, $invoice->billing_address_line1);
        $this->assertSame('FR', $invoice->billing_country);
    }
}
