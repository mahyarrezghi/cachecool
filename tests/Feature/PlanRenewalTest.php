<?php

namespace Tests\Feature;

use App\Mail\PlanRenewalInvoice;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PlanRenewalTest extends TestCase
{
    use RefreshDatabase;

    private function paidSubscription(User $user, array $attributes = []): Subscription
    {
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        return Subscription::factory()->create(array_merge([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'interval' => 'month',
            'starts_at' => now()->subDays(20),
            'ends_at' => now()->addDays(10),
        ], $attributes));
    }

    private function renewalInvoice(User $user): ?Invoice
    {
        return Invoice::query()
            ->where('user_id', $user->id)
            ->where('meta->type', 'plan_renewal')
            ->first();
    }

    public function test_renewal_invoice_is_created_within_the_lead_window(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $endsAt = now()->addDays(10)->startOfSecond();
        $subscription = $this->paidSubscription($user, ['ends_at' => $endsAt]);

        $this->artisan('billing:sync')->assertSuccessful();

        $invoice = $this->renewalInvoice($user);

        $this->assertNotNull($invoice);
        $this->assertSame('pending', $invoice->status);
        $this->assertTrue($invoice->isPlanRenewal());
        $this->assertSame($subscription->id, $invoice->subscription_id);
        $this->assertSame($plan->price_cents, $invoice->subtotal_cents);
        $this->assertSame($plan->price_cents, $invoice->amount_cents);
        $this->assertTrue($invoice->period_start->equalTo($endsAt));
        $this->assertTrue($invoice->period_end->equalTo($endsAt->copy()->addMonth()));

        Mail::assertQueued(PlanRenewalInvoice::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_renewal_invoice_uses_the_yearly_period(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $endsAt = now()->addDays(10)->startOfSecond();
        $this->paidSubscription($user, ['interval' => 'year', 'ends_at' => $endsAt]);

        $this->artisan('billing:sync')->assertSuccessful();

        $invoice = $this->renewalInvoice($user);

        $this->assertNotNull($invoice);
        $this->assertSame('year', $invoice->interval);
        $this->assertSame($plan->yearly_price_cents, $invoice->amount_cents);
        $this->assertTrue($invoice->period_end->equalTo($endsAt->copy()->addYear()));
    }

    public function test_renewal_invoice_is_not_created_before_the_lead_window(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user, ['ends_at' => now()->addDays(20)]);

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertNull($this->renewalInvoice($user));
    }

    public function test_renewal_invoice_is_not_created_twice(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user);

        $this->artisan('billing:sync')->assertSuccessful();
        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertSame(1, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_renewal_invoice_is_not_created_when_cancelled_at_period_end(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user, ['cancel_at_period_end' => true]);

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertNull($this->renewalInvoice($user));
    }

    public function test_renewal_invoice_is_not_created_for_free_plans(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $free = Plan::query()->where('slug', 'free')->firstOrFail();

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $free->id,
            'status' => 'active',
            'interval' => 'month',
            'starts_at' => now()->subDays(20),
            'ends_at' => now()->addDays(10),
        ]);

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertNull($this->renewalInvoice($user));
    }

    public function test_renewal_invoice_is_not_created_after_the_period_ended(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user, ['ends_at' => now()->subDay()]);

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertNull($this->renewalInvoice($user));
    }

    public function test_renewal_invoice_is_skipped_when_a_pending_plan_invoice_exists(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $this->paidSubscription($user);

        Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertSame(1, Invoice::query()->where('user_id', $user->id)->count());
        $this->assertNull($this->renewalInvoice($user));
    }

    public function test_paying_a_renewal_invoice_extends_the_subscription(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $subscription = $this->paidSubscription($user);

        $this->artisan('billing:sync')->assertSuccessful();

        $invoice = $this->renewalInvoice($user);
        $this->assertNotNull($invoice);

        $periodStart = $invoice->period_start->copy();
        $periodEnd = $invoice->period_end->copy();

        $this->assertTrue(app(BillingService::class)->markPaid($invoice, 'BANK-1', 'manual'));

        $subscription->refresh();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertTrue($subscription->starts_at->equalTo($periodStart));
        $this->assertTrue($subscription->ends_at->equalTo($periodEnd));
        $this->assertSame('active', $subscription->status);

        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertSame(1, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_cancelling_at_period_end_voids_a_pending_renewal_invoice(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user);

        $this->artisan('billing:sync')->assertSuccessful();

        $invoice = $this->renewalInvoice($user);
        $this->assertNotNull($invoice);

        $this->actingAs($user)->post(route('billing.cancel'))->assertRedirect();

        $this->assertSame('void', $invoice->fresh()->status);
    }

    public function test_resuming_allows_the_renewal_invoice_to_be_created_again(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user);

        $this->artisan('billing:sync')->assertSuccessful();
        $first = $this->renewalInvoice($user);
        $this->assertNotNull($first);

        $this->actingAs($user)->post(route('billing.cancel'))->assertRedirect();
        $this->actingAs($user)->post(route('billing.resume'))->assertRedirect();

        $this->artisan('billing:sync')->assertSuccessful();

        $renewals = Invoice::query()
            ->where('user_id', $user->id)
            ->where('meta->type', 'plan_renewal')
            ->get();

        $this->assertCount(2, $renewals);
        $this->assertSame('void', $renewals->firstWhere('id', $first->id)->status);
        $this->assertSame('pending', $renewals->firstWhere('id', '!=', $first->id)->status);
    }

    public function test_switching_plans_voids_a_stale_renewal_invoice(): void
    {
        Mail::fake();
        Settings::set('billing_renewal_lead_days', '14');

        $user = User::factory()->create();
        $this->paidSubscription($user);

        $this->artisan('billing:sync')->assertSuccessful();

        $renewal = $this->renewalInvoice($user);
        $this->assertNotNull($renewal);

        $agency = Plan::query()->where('slug', 'agency')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $agency))
            ->assertRedirect();

        $this->assertSame('void', $renewal->fresh()->status);
        $this->assertSame(1, Invoice::query()->where('user_id', $user->id)->where('status', 'pending')->count());
    }
}
