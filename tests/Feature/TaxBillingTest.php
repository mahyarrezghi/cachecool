<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TaxBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_tax_is_added_to_new_invoices(): void
    {
        Mail::fake();
        Settings::set('billing_tax_percent', '10');

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $pro))
            ->assertRedirect();

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();
        $expectedTax = (int) round($pro->price_cents * 0.10);

        $this->assertSame($pro->price_cents, $invoice->subtotal_cents);
        $this->assertSame($expectedTax, $invoice->tax_cents);
        $this->assertSame($pro->price_cents + $expectedTax, $invoice->amount_cents);
        $this->assertSame('10.00', (string) $invoice->tax_percent);
    }

    public function test_invoice_tax_rate_is_snapshotted(): void
    {
        Mail::fake();
        Settings::set('billing_tax_percent', '10');

        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($user)->post(route('billing.subscribe', $pro));

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();
        $originalTax = $invoice->tax_cents;

        Settings::set('billing_tax_percent', '25');

        $this->assertSame($originalTax, $invoice->fresh()->tax_cents);
        $this->assertSame('10.00', (string) $invoice->fresh()->tax_percent);
    }

    public function test_admin_recorded_payment_uses_net_amount_and_adds_tax(): void
    {
        Mail::fake();
        Settings::set('billing_tax_percent', '10');

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.billing.payments.store'), [
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'amount' => '100',
            'interval' => 'month',
        ])->assertRedirect();

        $invoice = Invoice::query()->where('user_id', $user->id)->latest('id')->firstOrFail();

        $this->assertSame(10000, $invoice->subtotal_cents);
        $this->assertSame(1000, $invoice->tax_cents);
        $this->assertSame(11000, $invoice->amount_cents);
    }
}
