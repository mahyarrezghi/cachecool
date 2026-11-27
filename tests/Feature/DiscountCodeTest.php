<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\DiscountRedemption;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DiscountCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function pro(): Plan
    {
        return Plan::query()->where('slug', 'pro')->firstOrFail();
    }

    private function pendingInvoice(User $user, string $interval = 'month'): Invoice
    {
        $this->actingAs($user)->post(route('billing.subscribe', $this->pro()), ['interval' => $interval]);

        return Invoice::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_admin_can_create_a_discount_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.discounts.store'), [
                'code' => 'summer20',
                'description' => 'Summer sale',
                'type' => DiscountCode::TYPE_PERCENT,
                'value' => '20',
                'once_per_user' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.discounts.index'));

        $this->assertDatabaseHas('discount_codes', [
            'code' => 'SUMMER20',
            'type' => DiscountCode::TYPE_PERCENT,
            'value' => 20,
            'currency' => Format::currency(),
            'once_per_user' => true,
            'is_active' => true,
        ]);

        $discount = DiscountCode::query()->where('code', 'SUMMER20')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.discounts.index'))->assertOk()->assertSee('SUMMER20');
        $this->actingAs($admin)->get(route('admin.discounts.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.discounts.edit', $discount))->assertOk()->assertSee('SUMMER20');
    }

    public function test_admin_can_update_and_deactivate_a_discount_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $discount = DiscountCode::factory()->create(['code' => 'OLD10']);

        $this->actingAs($admin)
            ->patch(route('admin.discounts.update', $discount), [
                'code' => 'fall10',
                'type' => DiscountCode::TYPE_FIXED,
                'value' => '5.00',
            ])
            ->assertRedirect(route('admin.discounts.index'));

        $discount->refresh();

        $this->assertSame('FALL10', $discount->code);
        $this->assertSame(DiscountCode::TYPE_FIXED, $discount->type);
        $this->assertSame(500, $discount->value);
        $this->assertFalse($discount->is_active);
    }

    public function test_clients_cannot_manage_discount_codes(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.discounts.index'))
            ->assertForbidden();
    }

    public function test_a_code_attached_to_an_invoice_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $discount = DiscountCode::factory()->create();
        Invoice::factory()->create([
            'discount_code_id' => $discount->id,
            'discount_code' => $discount->code,
            'discount_cents' => 100,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.discounts.destroy', $discount))
            ->assertSessionHasErrors('discount');

        $this->assertModelExists($discount);
    }

    public function test_a_percentage_code_recalculates_the_taxed_total(): void
    {
        Settings::set('billing_tax_percent', '10');
        $user = User::factory()->create();
        $discount = DiscountCode::factory()->create(['code' => 'SAVE20']);
        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)
            ->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'save20'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();

        $this->assertSame(1200, $invoice->subtotal_cents);
        $this->assertSame(240, $invoice->discount_cents);
        $this->assertSame($discount->id, $invoice->discount_code_id);
        $this->assertSame('SAVE20', $invoice->discount_code);
        $this->assertSame(96, $invoice->tax_cents);
        $this->assertSame(1056, $invoice->amount_cents);
        $this->assertSame('pending', $invoice->status);
    }

    public function test_a_fixed_code_is_capped_at_the_subtotal_and_activates_the_plan(): void
    {
        $user = User::factory()->create();
        DiscountCode::factory()->create([
            'code' => 'FULLPRICE',
            'type' => DiscountCode::TYPE_FIXED,
            'value' => 5000,
        ]);
        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)
            ->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'fullprice'])
            ->assertRedirect(route('billing.index'));

        $invoice->refresh();

        $this->assertSame(1200, $invoice->subtotal_cents);
        $this->assertSame(1200, $invoice->discount_cents);
        $this->assertSame(0, $invoice->amount_cents);
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('discount', $invoice->method);
        $this->assertStringStartsWith('DISCOUNT-', $invoice->reference);
        $this->assertSame($this->pro()->id, $user->fresh()->subscription->plan_id);
        $this->assertDatabaseHas('discount_redemptions', [
            'invoice_id' => $invoice->id,
            'user_id' => $user->id,
            'amount_cents' => 1200,
        ]);
    }

    public function test_inactive_future_and_expired_codes_are_rejected(): void
    {
        $user = User::factory()->create();
        $invoice = $this->pendingInvoice($user);

        $codes = [
            DiscountCode::factory()->create(['code' => 'HIDDEN', 'is_active' => false]),
            DiscountCode::factory()->create(['code' => 'SOON', 'starts_at' => now()->addDay()]),
            DiscountCode::factory()->create(['code' => 'OLD', 'expires_at' => now()->subDay()]),
        ];

        foreach ($codes as $code) {
            $this->actingAs($user)
                ->post(route('billing.checkout.discount.apply', $invoice), ['code' => $code->code])
                ->assertSessionHasErrors('code');
        }

        $this->assertSame(0, $invoice->fresh()->discount_cents);
    }

    public function test_a_code_that_reached_its_limit_is_rejected(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $discount = DiscountCode::factory()->create(['code' => 'ONCE', 'max_redemptions' => 1]);

        $paidInvoice = Invoice::factory()->create(['user_id' => $other->id, 'status' => 'paid']);
        DiscountRedemption::create([
            'discount_code_id' => $discount->id,
            'user_id' => $other->id,
            'invoice_id' => $paidInvoice->id,
            'amount_cents' => 100,
        ]);

        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)
            ->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'once'])
            ->assertSessionHasErrors('code');

        $this->assertSame(0, $invoice->fresh()->discount_cents);
    }

    public function test_once_per_customer_blocks_a_second_use(): void
    {
        $user = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'WELCOME', 'once_per_user' => true]);

        $first = $this->pendingInvoice($user);
        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $first), ['code' => 'welcome']);
        app(BillingService::class)->markPaid($first, 'BANK-1', 'manual');

        $second = $this->pendingInvoice($user);

        $this->actingAs($user)
            ->post(route('billing.checkout.discount.apply', $second), ['code' => 'welcome'])
            ->assertSessionHasErrors('code');

        $this->assertSame(0, $second->fresh()->discount_cents);
    }

    public function test_a_redemption_is_reserved_when_applied_and_confirmed_on_payment(): void
    {
        $user = User::factory()->create();
        $discount = DiscountCode::factory()->create(['code' => 'SAVE20']);
        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'save20']);

        $this->assertDatabaseHas('discount_redemptions', [
            'discount_code_id' => $discount->id,
            'invoice_id' => $invoice->id,
            'user_id' => $user->id,
            'amount_cents' => 240,
        ]);

        app(BillingService::class)->markPaid($invoice->fresh(), 'BANK-2', 'manual');

        $this->assertDatabaseCount('discount_redemptions', 1);
        $this->assertDatabaseHas('discount_redemptions', [
            'discount_code_id' => $discount->id,
            'invoice_id' => $invoice->id,
            'user_id' => $user->id,
            'amount_cents' => 240,
        ]);
    }

    public function test_a_pending_invoice_reserves_the_last_use(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'LAST', 'max_redemptions' => 1]);

        $first = $this->pendingInvoice($user);
        $this->actingAs($user)
            ->post(route('billing.checkout.discount.apply', $first), ['code' => 'last'])
            ->assertSessionHasNoErrors();

        $second = $this->pendingInvoice($other);
        $this->actingAs($other)
            ->post(route('billing.checkout.discount.apply', $second), ['code' => 'last'])
            ->assertSessionHasErrors('code');

        $this->assertSame(0, $second->fresh()->discount_cents);
        $this->assertDatabaseCount('discount_redemptions', 1);
    }

    public function test_voiding_an_invoice_releases_the_reserved_use(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'LAST', 'max_redemptions' => 1]);

        $first = $this->pendingInvoice($user);
        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $first), ['code' => 'last']);

        app(BillingService::class)->void($first);

        $second = $this->pendingInvoice($other);
        $this->actingAs($other)
            ->post(route('billing.checkout.discount.apply', $second), ['code' => 'last'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($second->fresh()->discount_code_id);
    }

    public function test_removing_an_applied_code_releases_the_reserved_use(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'LAST', 'max_redemptions' => 1]);

        $first = $this->pendingInvoice($user);
        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $first), ['code' => 'last']);

        $this->actingAs($user)
            ->delete(route('billing.checkout.discount.remove', $first))
            ->assertRedirect();

        $this->assertDatabaseMissing('discount_redemptions', ['invoice_id' => $first->id]);

        $second = $this->pendingInvoice($other);
        $this->actingAs($other)
            ->post(route('billing.checkout.discount.apply', $second), ['code' => 'last'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($second->fresh()->discount_code_id);
    }

    public function test_switching_codes_releases_the_previous_code(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $first = DiscountCode::factory()->create(['code' => 'ONE', 'max_redemptions' => 1]);
        $second = DiscountCode::factory()->create(['code' => 'TWO']);

        $invoice = $this->pendingInvoice($user);
        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'one']);
        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'two']);

        $this->assertDatabaseHas('discount_redemptions', [
            'invoice_id' => $invoice->id,
            'discount_code_id' => $second->id,
        ]);
        $this->assertDatabaseMissing('discount_redemptions', [
            'invoice_id' => $invoice->id,
            'discount_code_id' => $first->id,
        ]);

        $otherInvoice = $this->pendingInvoice($other);
        $this->actingAs($other)
            ->post(route('billing.checkout.discount.apply', $otherInvoice), ['code' => 'one'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_customer_can_remove_an_applied_code(): void
    {
        $user = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'SAVE20']);
        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'save20']);

        $this->actingAs($user)
            ->delete(route('billing.checkout.discount.remove', $invoice))
            ->assertRedirect();

        $invoice->refresh();

        $this->assertNull($invoice->discount_code_id);
        $this->assertNull($invoice->discount_code);
        $this->assertSame(0, $invoice->discount_cents);
        $this->assertSame(1200, $invoice->subtotal_cents);
        $this->assertSame(1200, $invoice->amount_cents);
    }

    public function test_domain_invoices_reject_discount_codes(): void
    {
        $user = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'SAVE20']);
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => null,
            'meta' => ['type' => 'domain', 'domain' => 'example.com'],
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'save20'])
            ->assertSessionHasErrors('code');

        $this->assertSame(0, $invoice->fresh()->discount_cents);
    }

    public function test_switching_interval_keeps_the_discount(): void
    {
        $user = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'SAVE20']);
        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'save20']);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $this->pro()), ['interval' => 'year'])
            ->assertRedirect();

        $invoice->refresh();

        $this->assertSame('year', $invoice->interval);
        $this->assertSame(12000, $invoice->subtotal_cents);
        $this->assertSame(2400, $invoice->discount_cents);
        $this->assertSame(9600, $invoice->amount_cents);
        $this->assertSame('SAVE20', $invoice->discount_code);
    }

    public function test_checkout_and_invoice_pages_show_the_applied_code(): void
    {
        $user = User::factory()->create();
        DiscountCode::factory()->create(['code' => 'SAVE20']);
        $invoice = $this->pendingInvoice($user);

        $this->actingAs($user)
            ->get(route('billing.checkout.show', $invoice))
            ->assertOk()
            ->assertSee('Discount code');

        $this->actingAs($user)->post(route('billing.checkout.discount.apply', $invoice), ['code' => 'save20']);

        $this->actingAs($user)
            ->get(route('billing.checkout.show', $invoice))
            ->assertOk()
            ->assertSee('SAVE20')
            ->assertSee('Remove code');

        $this->actingAs($user)
            ->get(route('billing.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Discount (SAVE20)')
            ->assertSee('€2.40');
    }
}
