<?php

namespace Tests\Feature;

use App\Mail\InvoicePaid;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_billing_pages_render(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $free = Plan::where('slug', 'free')->firstOrFail();

        $this->actingAs($admin)->get('/admin/plans')->assertOk()->assertSee('Free');
        $this->actingAs($admin)->get('/admin/plans/create')->assertOk();
        $this->actingAs($admin)->get(route('admin.plans.edit', $free))->assertOk();
        $this->actingAs($admin)->get('/admin/billing')->assertOk();
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Grace period');
    }

    public function test_clients_cannot_manage_plans_or_billing(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get('/admin/plans')->assertForbidden();
        $this->actingAs($client)->get('/admin/billing')->assertForbidden();
    }

    public function test_admin_can_create_and_update_a_plan(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => 'Starter',
            'price' => '9.50',
            'yearly_price' => '95.00',
            'max_sites' => 3,
            'custom_domain' => 1,
            'features' => "Three websites\nCustom domain",
            'is_active' => 1,
        ])->assertRedirect(route('admin.plans.index'));

        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $this->assertSame(950, $plan->price_cents);
        $this->assertSame(9500, $plan->yearly_price_cents);
        $this->assertSame(['Three websites', 'Custom domain'], $plan->features);

        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), [
            'name' => 'Starter Plus',
            'slug' => 'starter',
            'price' => '12',
            'max_sites' => 4,
            'custom_domain' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.plans.index'));

        $this->assertSame('Starter Plus', $plan->fresh()->name);
        $this->assertSame(4, $plan->fresh()->max_sites);
    }

    public function test_only_one_plan_is_default(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => 'New Default',
            'price' => '0',
            'max_sites' => 1,
            'is_active' => 1,
            'is_default' => 1,
        ])->assertRedirect();

        $this->assertSame(Plan::where('slug', 'new-default')->value('id'), Plan::defaultPlan()->id);
        $this->assertSame(1, Plan::where('is_default', true)->count());
    }

    public function test_default_and_used_plans_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $free = Plan::where('slug', 'free')->firstOrFail();

        $this->actingAs($admin)->delete(route('admin.plans.destroy', $free))->assertSessionHasErrors('plan');

        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $pro->id]);

        $this->actingAs($admin)->delete(route('admin.plans.destroy', $pro))->assertSessionHasErrors('plan');
    }

    public function test_admin_can_record_a_payment_and_activate_a_plan(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.billing.payments.store'), [
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'amount' => '25.00',
            'reference' => 'BANK-123',
        ])->assertRedirect();

        $subscription = $user->fresh()->subscription;
        $this->assertSame($pro->id, $subscription->plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertNotNull($subscription->ends_at);

        $invoice = Invoice::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(2500, $invoice->amount_cents);
        $this->assertSame('BANK-123', $invoice->reference);
        Mail::assertQueued(InvoicePaid::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_admin_can_create_a_yearly_only_plan(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => 'Annual',
            'price' => '9.00',
            'yearly_price' => '99.00',
            'yearly_only' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.plans.index'));

        $plan = Plan::where('slug', 'annual')->firstOrFail();

        $this->assertTrue($plan->yearly_only);
        $this->assertTrue($plan->isYearlyOnly());
        $this->assertFalse($plan->allowsMonthly());
    }

    public function test_admin_cannot_record_a_monthly_payment_for_a_yearly_only_plan(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $plan = Plan::factory()->yearlyOnly()->create();

        $this->actingAs($admin)->post(route('admin.billing.payments.store'), [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'interval' => 'month',
        ])->assertSessionHasErrors('interval');

        $this->assertSame(0, Invoice::where('user_id', $user->id)->count());
    }

    public function test_admin_can_record_a_yearly_payment(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.billing.payments.store'), [
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'interval' => 'year',
        ])->assertRedirect();

        $invoice = Invoice::where('user_id', $user->id)->firstOrFail();
        $subscription = $user->fresh()->subscription;

        $this->assertSame('year', $invoice->interval);
        $this->assertSame($pro->yearly_price_cents, $invoice->amount_cents);
        $this->assertSame('year', $subscription->interval);
        $this->assertTrue($subscription->ends_at->greaterThan(now()->addMonths(11)));
    }

    public function test_marking_an_invoice_paid_is_idempotent(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.billing.invoices.paid', $invoice), ['reference' => 'REF-1'])
            ->assertRedirect();

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('REF-1', $invoice->reference);
        $this->assertSame($pro->id, $user->fresh()->subscription->plan_id);

        $this->actingAs($admin)
            ->post(route('admin.billing.invoices.paid', $invoice))
            ->assertSessionHasErrors('invoice');
    }

    public function test_admin_can_void_a_pending_invoice(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.billing.invoices.void', $invoice))->assertRedirect();

        $this->assertSame('void', $invoice->fresh()->status);
    }

    public function test_admin_can_update_billing_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('admin.settings.billing.update'), [
            'billing_grace_days' => 14,
            'billing_reminder_days' => 5,
            'billing_renewal_lead_days' => 21,
            'billing_company' => 'Acme Ltd',
            'billing_instructions' => "Bank: 123\nReference: invoice number",
            'card2crypto_wallet' => '0xF977814e90dA44bFA03b6295A0616a897441aceC',
        ])->assertRedirect();

        $this->assertSame('14', Settings::get('billing_grace_days'));
        $this->assertSame('5', Settings::get('billing_reminder_days'));
        $this->assertSame('21', Settings::get('billing_renewal_lead_days'));
        $this->assertSame('Acme Ltd', Settings::get('billing_company'));
        $this->assertSame('0xF977814e90dA44bFA03b6295A0616a897441aceC', Settings::get('card2crypto_wallet'));

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Acme Ltd');
    }

    public function test_admin_can_enable_and_disable_payment_methods(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('admin.settings.payments.update'), [
            'methods' => ['manual', 'sandbox'],
        ])->assertRedirect();

        $enabled = json_decode((string) Settings::get('payment_methods'), true);

        $this->assertTrue($enabled['manual']);
        $this->assertTrue($enabled['sandbox']);

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Payment methods')->assertSee('Sandbox');

        $this->actingAs($admin)->patch(route('admin.settings.payments.update'), [
            'methods' => ['sandbox'],
        ])->assertRedirect();

        $enabled = json_decode((string) Settings::get('payment_methods'), true);

        $this->assertFalse($enabled['manual']);
        $this->assertTrue($enabled['sandbox']);
    }

    public function test_admin_can_configure_gateway_billing_and_country_rules(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('admin.settings.payments.update'), [
            'methods' => ['sandbox'],
            'requires_billing' => ['sandbox' => '1'],
            'blocked_countries' => ['sandbox' => ['US', 'IR']],
        ])->assertRedirect();

        $requiresBilling = json_decode((string) Settings::get('payment_requires_billing'), true);
        $blockedCountries = json_decode((string) Settings::get('payment_blocked_countries'), true);

        $this->assertTrue($requiresBilling['sandbox']);
        $this->assertSame(['US', 'IR'], $blockedCountries['sandbox']);

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertSee('Require billing details')
            ->assertSee('Disabled in countries');

        $this->actingAs($admin)->patch(route('admin.settings.payments.update'), [
            'methods' => ['sandbox'],
            'blocked_countries' => ['sandbox' => ['ZZ']],
        ])->assertSessionHasErrors('blocked_countries.sandbox.0');
    }

    public function test_admin_can_cancel_and_resume_a_customer_subscription(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $subscription = Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $pro->id]);

        $this->actingAs($admin)
            ->post(route('admin.billing.subscriptions.cancel', $user))
            ->assertRedirect();

        $this->assertTrue($subscription->fresh()->cancel_at_period_end);

        $this->actingAs($admin)
            ->post(route('admin.billing.subscriptions.resume', $user))
            ->assertRedirect();

        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
    }

    public function test_admin_can_downgrade_a_customer_to_free(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $pro->id]);

        $this->actingAs($admin)
            ->post(route('admin.billing.subscriptions.downgrade', $user))
            ->assertRedirect();

        $subscription = $user->fresh()->subscription;
        $this->assertSame('free', $subscription->plan->slug);
        $this->assertNull($subscription->ends_at);
    }
}
