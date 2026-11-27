<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\Gateways\NowPaymentsGateway;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NowPaymentsGatewayTest extends TestCase
{
    use RefreshDatabase;

    private function configureGateway(): void
    {
        config([
            'payments.nowpayments.api_key' => 'test-api-key',
            'payments.nowpayments.ipn_secret' => 'test-ipn-secret',
            'payments.nowpayments.sandbox' => false,
        ]);

        Settings::set('payment_methods', json_encode([
            'manual' => false,
            'sandbox' => false,
            NowPaymentsGateway::KEY => true,
        ]));
    }

    private function pendingInvoice(User $user, Plan $plan, int $amountCents = 1200): Invoice
    {
        return Invoice::factory()->for($user)->create([
            'plan_id' => $plan->id,
            'amount_cents' => $amountCents,
            'currency' => 'EUR',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sign(array $payload): string
    {
        $sorted = $this->sortRecursive($payload);

        return hash_hmac('sha512', json_encode($sorted, JSON_UNESCAPED_SLASHES), 'test-ipn-secret');
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function sortRecursive(array $value): array
    {
        ksort($value);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortRecursive($item);
            }
        }

        return $value;
    }

    public function test_checkout_creates_a_nowpayments_invoice_and_redirects(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'api.nowpayments.io/v1/invoice' => Http::response([
                'id' => '123',
                'invoice_url' => 'https://nowpayments.io/payment/?iid=123',
            ], 201),
        ]);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $plan), ['interval' => 'month'])
            ->assertRedirect();

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => NowPaymentsGateway::KEY])
            ->assertRedirect('https://nowpayments.io/payment/?iid=123');

        Http::assertSent(function (ClientRequest $request) use ($invoice): bool {
            $data = $request->data();

            return $request->url() === 'https://api.nowpayments.io/v1/invoice'
                && $request->hasHeader('x-api-key', 'test-api-key')
                && $data['order_id'] === $invoice->uuid
                && (int) round((float) $data['price_amount'] * 100) === $invoice->amount_cents
                && $data['price_currency'] === strtolower($invoice->currency)
                && $data['ipn_callback_url'] === route('webhooks.nowpayments');
        });

        $this->assertSame(
            'https://nowpayments.io/payment/?iid=123',
            $invoice->fresh()->meta['nowpayments']['invoice_url'],
        );
    }

    public function test_checkout_reuses_an_existing_invoice_link_for_the_same_amount(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'api.nowpayments.io/v1/invoice' => Http::response([
                'id' => '123',
                'invoice_url' => 'https://nowpayments.io/payment/?iid=123',
            ], 201),
        ]);

        $this->actingAs($user)->post(route('billing.subscribe', $plan), ['interval' => 'month']);
        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => NowPaymentsGateway::KEY])
            ->assertRedirect('https://nowpayments.io/payment/?iid=123');

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => NowPaymentsGateway::KEY])
            ->assertRedirect('https://nowpayments.io/payment/?iid=123');

        Http::assertSentCount(1);
    }

    public function test_checkout_shows_an_error_when_nowpayments_is_unavailable(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'api.nowpayments.io/v1/invoice' => Http::response([], 500),
        ]);

        $this->actingAs($user)
            ->post(route('billing.subscribe', $plan), ['interval' => 'month'])
            ->assertRedirect();

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => NowPaymentsGateway::KEY])
            ->assertSessionHasErrors('method');

        $this->assertSame(
            'pending',
            $invoice->fresh()->status,
        );
    }

    public function test_finished_webhook_marks_the_invoice_paid(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        $payload = [
            'payment_id' => 987654321,
            'payment_status' => 'finished',
            'price_amount' => 12,
            'price_currency' => 'eur',
            'order_id' => $invoice->uuid,
        ];

        $this->postJson('/webhooks/nowpayments', $payload, [
            'x-nowpayments-sig' => $this->sign($payload),
        ])->assertOk();

        $invoice->refresh();

        $this->assertTrue($invoice->isPaid());
        $this->assertSame('NP-987654321', $invoice->reference);
        $this->assertSame(NowPaymentsGateway::KEY, $invoice->method);

        $subscription = $user->fresh()->subscription;
        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame(NowPaymentsGateway::KEY, $subscription->provider);
    }

    public function test_webhook_rejects_an_invalid_signature(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        $payload = [
            'payment_id' => 987654321,
            'payment_status' => 'finished',
            'price_amount' => 12,
            'price_currency' => 'eur',
            'order_id' => $invoice->uuid,
        ];

        $this->postJson('/webhooks/nowpayments', $payload, [
            'x-nowpayments-sig' => $this->sign(['order_id' => 'other']),
        ])->assertStatus(401);

        $this->assertFalse($invoice->fresh()->isPaid());
    }

    public function test_webhook_does_not_mark_a_mismatched_amount_as_paid(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        $payload = [
            'payment_id' => 987654321,
            'payment_status' => 'finished',
            'price_amount' => 1,
            'price_currency' => 'eur',
            'order_id' => $invoice->uuid,
        ];

        $this->postJson('/webhooks/nowpayments', $payload, [
            'x-nowpayments-sig' => $this->sign($payload),
        ])->assertOk();

        $this->assertFalse($invoice->fresh()->isPaid());
    }

    public function test_webhook_leaves_the_invoice_pending_until_the_payment_is_finished(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        $payload = [
            'payment_id' => 987654321,
            'payment_status' => 'confirming',
            'price_amount' => 12,
            'price_currency' => 'eur',
            'order_id' => $invoice->uuid,
        ];

        $this->postJson('/webhooks/nowpayments', $payload, [
            'x-nowpayments-sig' => $this->sign($payload),
        ])->assertOk();

        $this->assertFalse($invoice->fresh()->isPaid());
    }

    public function test_duplicate_finished_webhooks_are_idempotent(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        $payload = [
            'payment_id' => 987654321,
            'payment_status' => 'finished',
            'price_amount' => 12,
            'price_currency' => 'eur',
            'order_id' => $invoice->uuid,
        ];

        $signature = $this->sign($payload);

        $this->postJson('/webhooks/nowpayments', $payload, ['x-nowpayments-sig' => $signature])->assertOk();
        $endsAt = $user->fresh()->subscription->ends_at;

        $this->postJson('/webhooks/nowpayments', $payload, ['x-nowpayments-sig' => $signature])->assertOk();

        $this->assertSame($endsAt->toIso8601String(), $user->fresh()->subscription->ends_at->toIso8601String());
    }
}
