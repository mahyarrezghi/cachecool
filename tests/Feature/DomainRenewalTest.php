<?php

namespace Tests\Feature;

use App\Models\DomainOrder;
use App\Models\Site;
use App\Models\User;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class DomainRenewalTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user): Site
    {
        return Site::factory()->for($user)->create([
            'name' => 'Domain Renewal',
            'slug' => 'domain-renewal',
        ]);
    }

    public function test_renewal_order_and_invoice_are_created_within_the_lead_window(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $original = DomainOrder::factory()
            ->completedAt(now()->subDays(350))
            ->create([
                'user_id' => $user->id,
                'site_id' => $site->id,
                'domain' => 'mybrand.com',
                'cost_cents' => 1500,
                'price_cents' => 1950,
                'currency' => 'EUR',
            ]);

        $this->artisan('domains:renewals')->assertExitCode(0);

        $renewal = DomainOrder::query()->where('renewal_of_id', $original->id)->firstOrFail();

        $this->assertSame($user->id, $renewal->user_id);
        $this->assertSame($site->id, $renewal->site_id);
        $this->assertSame('mybrand.com', $renewal->domain);
        $this->assertSame(DomainOrder::STATUS_PENDING_PAYMENT, $renewal->status);
        $this->assertSame(1500, $renewal->cost_cents);
        $this->assertSame(1950, $renewal->price_cents);
        $this->assertSame('EUR', $renewal->currency);
        $this->assertTrue($renewal->period_start->equalTo($original->period_end));
        $this->assertTrue($renewal->period_end->equalTo($original->period_end->copy()->addYear()));

        $invoice = $renewal->invoice;

        $this->assertNotNull($invoice);
        $this->assertSame('pending', $invoice->status);
        $this->assertTrue($invoice->isDomainOrder());
        $this->assertTrue($invoice->isDomainRenewal());
        $this->assertSame('Domain renewal — mybrand.com', $invoice->description());
        $this->assertSame(1950, $invoice->subtotal_cents);
        $this->assertTrue($invoice->period_start->equalTo($renewal->period_start));
        $this->assertTrue($invoice->period_end->equalTo($renewal->period_end));
    }

    public function test_renewal_is_not_created_before_the_lead_window(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        DomainOrder::factory()->completedAt(now()->subMonthsNoOverflow(6))->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
        ]);

        $this->artisan('domains:renewals')->assertExitCode(0);

        $this->assertSame(1, DomainOrder::query()->count());
    }

    public function test_renewal_is_not_created_twice(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        DomainOrder::factory()->completedAt(now()->subDays(350))->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
        ]);

        $this->artisan('domains:renewals')->assertExitCode(0);
        $this->artisan('domains:renewals')->assertExitCode(0);

        $this->assertSame(1, DomainOrder::query()->whereNotNull('renewal_of_id')->count());
    }

    public function test_a_cancelled_renewal_allows_a_new_one(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $original = DomainOrder::factory()->completedAt(now()->subDays(350))->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
        ]);

        $original->renewals()->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
            'domain' => $original->domain,
            'status' => DomainOrder::STATUS_CANCELLED,
            'cost_cents' => $original->cost_cents,
            'price_cents' => $original->price_cents,
            'currency' => $original->currency,
            'period_start' => $original->period_end,
            'period_end' => $original->period_end->copy()->addYear(),
        ]);

        $this->artisan('domains:renewals')->assertExitCode(0);

        $this->assertSame(2, $original->renewals()->count());
        $this->assertSame(1, $original->renewals()->where('status', '!=', DomainOrder::STATUS_CANCELLED)->count());
    }

    public function test_paying_a_renewal_invoice_marks_the_order_paid_without_changing_the_plan(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $plan = $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);
        $subscription = $user->subscription;

        DomainOrder::factory()->completedAt(now()->subDays(350))->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
        ]);

        $this->artisan('domains:renewals')->assertExitCode(0);

        $renewal = DomainOrder::query()->whereNotNull('renewal_of_id')->firstOrFail();

        $paid = app(BillingService::class)->markPaid($renewal->invoice, 'BANK-123', 'manual');

        $this->assertTrue($paid);
        $this->assertSame('paid', $renewal->invoice->fresh()->status);
        $this->assertSame(DomainOrder::STATUS_PAID, $renewal->fresh()->status);
        $this->assertNotNull($renewal->fresh()->paid_at);

        $this->assertSame($plan->id, $subscription->fresh()->plan_id);
        $this->assertSame('active', $subscription->fresh()->status);
    }

    public function test_completing_a_renewal_does_not_touch_the_site_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $site->forceFill([
            'custom_domain' => 'mybrand.com',
            'domain_verified_at' => now()->subYear(),
            'domain_status' => 'active',
        ])->save();

        $original = DomainOrder::factory()->completedAt(now()->subDays(350))->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
            'domain' => 'mybrand.com',
        ]);

        $this->artisan('domains:renewals')->assertExitCode(0);

        $renewal = DomainOrder::query()->where('renewal_of_id', $original->id)->firstOrFail();
        $renewal->markPaid();

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.complete', $renewal))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(DomainOrder::STATUS_COMPLETED, $renewal->fresh()->status);
        $this->assertSame('mybrand.com', $site->fresh()->custom_domain);
        $this->assertSame('active', $site->fresh()->domain_status);
        $this->assertNotNull($site->fresh()->domain_verified_at);
        $this->assertTrue($renewal->fresh()->period_end->equalTo($renewal->period_start->copy()->addYear()));
    }
}
