<?php

namespace Tests\Feature;

use App\Mail\NewInvoiceRequested;
use App\Mail\SubscriptionExpired;
use App\Mail\SubscriptionReminder;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Services\Templates\TemplateRepository;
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
        $repository = app(TemplateRepository::class);

        $site = $user->sites()->create(array_merge([
            'name' => 'Site '.$slug,
            'slug' => $slug,
            'template_slug' => 'northwind',
        ], $attributes));

        foreach ($repository->pages('northwind') as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['name'] ?? $page['title'],
            ]);
        }

        return $site;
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
            ->assertRedirect(route('billing.index'));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('pending', $invoice->status);
        $this->assertSame($pro->price_cents, $invoice->amount_cents);
        $this->assertSame('free', app(PlanAccess::class)->effectivePlan($user->fresh())->slug);
        Mail::assertSent(NewInvoiceRequested::class, fn ($mail) => $mail->hasTo($admin->email));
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

    public function test_sync_reminds_once_before_expiry(): void
    {
        Mail::fake();
        Settings::set('billing_reminder_days', '3');

        $user = User::factory()->create();
        $subscription = $this->paid($user, null, '+2 days');

        $this->artisan('billing:sync')->assertSuccessful();
        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertNotNull($subscription->fresh()->reminded_at);
        Mail::assertSent(SubscriptionReminder::class, 1);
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

        $this->assertSame(1, Mail::sent(SubscriptionExpired::class)->count());
    }

    public function test_customer_can_request_a_yearly_invoice(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro), ['interval' => 'year'])
            ->assertRedirect(route('billing.index'));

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

        $this->actingAs($user)->get('/billing')->assertOk()->assertSee('Free');
        $this->get('/pricing')->assertOk()->assertSee('Pro')->assertSee('$120.00/yr');
    }
}
