<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\Gateways\Card2CryptoGateway;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Card2CryptoGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const WALLET = '0xF977814e90dA44bFA03b6295A0616a897441aceC';

    private const POLYGON_ADDRESS = '0xa3115EF321463f0Cf20F3F97b5de63b68bda9F65';

    private function configureGateway(): void
    {
        config([
            'payments.card2crypto.wallet' => self::WALLET,
            'payments.card2crypto.timeout' => 5,
        ]);

        Settings::set('payment_methods', json_encode([
            'manual' => false,
            'sandbox' => false,
            Card2CryptoGateway::KEY => true,
        ]));
    }

    private function pendingInvoice(User $user, Plan $plan, int $amountCents = 1200): Invoice
    {
        return Invoice::factory()->for($user)->create([
            'plan_id' => $plan->id,
            'amount_cents' => $amountCents,
            'currency' => 'EUR',
            'meta' => [
                Card2CryptoGateway::KEY => [
                    'address_in' => 'ENCADDRESS%3D%3D',
                    'polygon_address_in' => self::POLYGON_ADDRESS,
                    'ipn_token' => 'ipn-token',
                    'payment_url' => 'https://pay.card2crypto.org/pay.php?address=ENCADDRESS%3D%3D',
                    'amount_cents' => $amountCents,
                    'currency' => 'EUR',
                ],
            ],
        ]);
    }

    public function test_checkout_sends_the_customer_to_the_connector_page(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake();

        $this->actingAs($user)
            ->post(route('billing.subscribe', $plan), ['interval' => 'month'])
            ->assertRedirect(route('billing.checkout.show', Invoice::query()->firstOrFail()));

        $invoice = Invoice::query()->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.checkout.start', $invoice), ['method' => Card2CryptoGateway::KEY])
            ->assertRedirect(route('billing.gateway', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]));

        Http::assertNothingSent();
    }

    public function test_connector_page_renders_for_the_customer(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $invoice = $this->pendingInvoice($user, Plan::query()->where('slug', 'pro')->firstOrFail());

        $this->actingAs($user)
            ->get(route('billing.gateway', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]))
            ->assertOk()
            ->assertSee($invoice->number);
    }

    public function test_connector_creates_a_wallet_and_returns_the_hosted_url(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'api.card2crypto.org/control/wallet.php*' => Http::response([
                'address_in' => 'ENCADDRESS%3D%3D',
                'polygon_address_in' => self::POLYGON_ADDRESS,
                'ipn_token' => 'ipn-token',
            ]),
        ]);

        $this->actingAs($user)->post(route('billing.subscribe', $plan), ['interval' => 'month']);

        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $expected = 'https://pay.card2crypto.org/pay.php?address=ENCADDRESS%3D%3D&'.http_build_query([
            'amount' => '12.00',
            'email' => $user->email,
            'currency' => 'EUR',
        ], '', '&', PHP_QUERY_RFC3986);

        $this->actingAs($user)
            ->postJson(route('billing.gateway.url', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]))
            ->assertOk()
            ->assertJson(['url' => $expected]);

        Http::assertSent(function (ClientRequest $request) use ($invoice): bool {
            $data = $request->data();

            return str_contains($request->url(), 'api.card2crypto.org/control/wallet.php')
                && $data['address'] === self::WALLET
                && $data['callback'] === route('webhooks.card2crypto', ['order' => $invoice->uuid]);
        });

        $meta = $invoice->fresh()->meta[Card2CryptoGateway::KEY];
        $this->assertSame('ENCADDRESS%3D%3D', $meta['address_in']);
        $this->assertSame(self::POLYGON_ADDRESS, $meta['polygon_address_in']);
        $this->assertSame('ipn-token', $meta['ipn_token']);
        $this->assertSame($expected, $meta['payment_url']);
    }

    public function test_admin_wallet_setting_overrides_the_environment_value(): void
    {
        Mail::fake();
        $this->configureGateway();
        Settings::set('card2crypto_wallet', '0x1111111111111111111111111111111111111111');

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'api.card2crypto.org/control/wallet.php*' => Http::response([
                'address_in' => 'ENCADDRESS%3D%3D',
                'polygon_address_in' => self::POLYGON_ADDRESS,
                'ipn_token' => 'ipn-token',
            ]),
        ]);

        $this->actingAs($user)->post(route('billing.subscribe', $plan), ['interval' => 'month']);
        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)
            ->postJson(route('billing.gateway.url', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]))
            ->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => $request->data()['address'] === '0x1111111111111111111111111111111111111111');
    }

    public function test_connector_reuses_an_existing_payment_link_for_the_same_amount(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'api.card2crypto.org/control/wallet.php*' => Http::response([
                'address_in' => 'ENCADDRESS%3D%3D',
                'polygon_address_in' => self::POLYGON_ADDRESS,
                'ipn_token' => 'ipn-token',
            ]),
        ]);

        $this->actingAs($user)->post(route('billing.subscribe', $plan), ['interval' => 'month']);
        $invoice = Invoice::query()->where('user_id', $user->id)->firstOrFail();
        $url = route('billing.gateway.url', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]);

        $this->actingAs($user)->postJson($url)->assertOk();
        $this->actingAs($user)->postJson($url)->assertOk();

        Http::assertSentCount(1);
    }

    public function test_connector_returns_an_error_when_no_wallet_is_configured(): void
    {
        Mail::fake();
        $this->configureGateway();
        config(['payments.card2crypto.wallet' => null]);

        $user = User::factory()->create();
        $invoice = $this->pendingInvoice($user, Plan::query()->where('slug', 'pro')->firstOrFail());

        $this->actingAs($user)
            ->postJson(route('billing.gateway.url', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]))
            ->assertStatus(422)
            ->assertJsonStructure(['error']);

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    public function test_connector_returns_an_error_when_wallet_creation_fails(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $invoice = Invoice::factory()->for($user)->create([
            'plan_id' => Plan::query()->where('slug', 'pro')->firstOrFail()->id,
            'amount_cents' => 1200,
            'currency' => 'EUR',
        ]);

        Http::fake([
            'api.card2crypto.org/control/wallet.php*' => Http::response([], 500),
        ]);

        $this->actingAs($user)
            ->postJson(route('billing.gateway.url', ['invoice' => $invoice, 'method' => Card2CryptoGateway::KEY]))
            ->assertStatus(422)
            ->assertJsonStructure(['error']);

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    public function test_unsupported_currency_is_rejected(): void
    {
        $this->configureGateway();

        $invoice = Invoice::factory()->create(['currency' => 'GBP']);

        $this->expectException(\RuntimeException::class);

        app(Card2CryptoGateway::class)->checkoutUrl($invoice);
    }

    public function test_paid_callback_marks_the_invoice_paid(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        Http::fake([
            'card2crypto.org/control/payment-status.php*' => Http::response(['status' => 'paid'], 200),
        ]);

        $this->get(route('webhooks.card2crypto', [
            'order' => $invoice->uuid,
            'address_in' => self::POLYGON_ADDRESS,
            'txid_in' => '0xdeadbeef',
        ]))->assertOk();

        $invoice->refresh();

        $this->assertTrue($invoice->isPaid());
        $this->assertSame('C2C-0xdeadbeef', $invoice->reference);
        $this->assertSame(Card2CryptoGateway::KEY, $invoice->method);

        $subscription = $user->fresh()->subscription;
        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame(Card2CryptoGateway::KEY, $subscription->provider);
    }

    public function test_callback_with_a_mismatched_address_is_ignored(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        Http::fake([
            'card2crypto.org/control/payment-status.php*' => Http::response(['status' => 'paid'], 200),
        ]);

        $this->get(route('webhooks.card2crypto', [
            'order' => $invoice->uuid,
            'address_in' => '0x0000000000000000000000000000000000000000',
            'txid_in' => '0xdeadbeef',
        ]))->assertOk();

        $this->assertFalse($invoice->fresh()->isPaid());
        Http::assertNothingSent();
    }

    public function test_unsettled_payment_does_not_mark_the_invoice_paid(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        Http::fake([
            'card2crypto.org/control/payment-status.php*' => Http::response(['status' => 'unpaid'], 200),
        ]);

        $this->get(route('webhooks.card2crypto', [
            'order' => $invoice->uuid,
            'address_in' => self::POLYGON_ADDRESS,
            'txid_in' => '0xdeadbeef',
        ]))->assertOk();

        $this->assertFalse($invoice->fresh()->isPaid());
    }

    public function test_duplicate_callbacks_are_idempotent(): void
    {
        Mail::fake();
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        Http::fake([
            'card2crypto.org/control/payment-status.php*' => Http::response(['status' => 'paid'], 200),
        ]);

        $url = route('webhooks.card2crypto', [
            'order' => $invoice->uuid,
            'address_in' => self::POLYGON_ADDRESS,
            'txid_in' => '0xdeadbeef',
        ]);

        $this->get($url)->assertOk();
        $endsAt = $user->fresh()->subscription->ends_at;

        $this->get($url)->assertOk();

        $this->assertSame($endsAt->toIso8601String(), $user->fresh()->subscription->ends_at->toIso8601String());
    }

    public function test_callback_for_an_unknown_order_is_accepted_without_action(): void
    {
        $this->configureGateway();

        Http::fake();

        $this->get(route('webhooks.card2crypto', [
            'order' => 'not-an-invoice',
            'address_in' => self::POLYGON_ADDRESS,
        ]))->assertOk();

        Http::assertNothingSent();
    }

    public function test_callback_returns_503_when_the_status_check_fails(): void
    {
        $this->configureGateway();

        $user = User::factory()->create();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();
        $invoice = $this->pendingInvoice($user, $plan);

        Http::fake([
            'card2crypto.org/control/payment-status.php*' => Http::response([], 500),
        ]);

        $this->get(route('webhooks.card2crypto', [
            'order' => $invoice->uuid,
            'address_in' => self::POLYGON_ADDRESS,
        ]))->assertStatus(503);

        $this->assertFalse($invoice->fresh()->isPaid());
    }
}
