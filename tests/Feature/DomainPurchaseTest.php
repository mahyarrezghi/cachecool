<?php

namespace Tests\Feature;

use App\Models\DomainClaim;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Site;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Settings;
use App\Support\TransientCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\GrantsPaidPlan;
use Tests\TestCase;

class DomainPurchaseTest extends TestCase
{
    use GrantsPaidPlan, RefreshDatabase;

    private function makeSite(User $user, string $slug = 'domain-shop'): Site
    {
        return Site::factory()->for($user)->create([
            'name' => 'Domain Shop',
            'slug' => $slug,
        ]);
    }

    private function fakeAvailability(array $domains): void
    {
        Http::fake([
            'https://njal.la/list/*' => Http::response($domains, 200),
        ]);
    }

    private function availableDomain(string $domain = 'mybrand.com', int $price = 15): array
    {
        return [
            'domain' => $domain,
            'status' => 'available',
            'label' => 'label-success',
            'title' => 'Available',
            'id' => str_replace('.', '', $domain),
            'price' => $price,
            'display_name' => $domain,
            'note' => '',
        ];
    }

    public function test_search_shows_only_available_domains_with_markup(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([
            $this->availableDomain('mybrand.com', 15),
            [
                'domain' => 'mybrand.net',
                'status' => 'taken',
                'label' => 'label-danger',
                'title' => 'Transfer domain',
                'price' => 15,
                'display_name' => 'mybrand.net',
                'note' => '',
            ],
            [
                'domain' => 'mybrand.org',
                'status' => 'unavailable',
                'title' => 'Unavailable',
                'price' => 20,
                'display_name' => 'mybrand.org',
                'note' => '',
            ],
        ]);

        $this->actingAs($user)
            ->get(route('sites.domains.buy.search', ['site' => $site, 'q' => 'mybrand']))
            ->assertOk()
            ->assertSee('mybrand.com')
            ->assertSee('€19.50')
            ->assertDontSee('mybrand.net')
            ->assertDontSee('mybrand.org');
    }

    public function test_search_normalizes_the_query_before_calling_njalla(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)
            ->get(route('sites.domains.buy.search', ['site' => $site, 'q' => 'https://www.MyBrand.com/shop']))
            ->assertOk();

        Http::assertSent(fn (Request $request) => ($request['search'] ?? null) === 'mybrand.com');
    }

    public function test_repeated_searches_reuse_the_transient_cache(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $url = route('sites.domains.buy.search', ['site' => $site, 'q' => 'mybrand.com']);

        $this->actingAs($user)->get($url)->assertOk();
        $this->actingAs($user)->get($url)->assertOk();

        Http::assertSentCount(1);

        TransientCache::forget('domains:availability:mybrand.com');

        $this->actingAs($user)->get($url)->assertOk();

        Http::assertSentCount(2);
    }

    public function test_njalla_failures_show_a_friendly_message(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        Http::fake([
            'https://njal.la/list/*' => Http::response('upstream error', 500),
        ]);

        $this->actingAs($user)
            ->get(route('sites.domains.buy.search', ['site' => $site, 'q' => 'mybrand.com']))
            ->assertOk()
            ->assertSee('Domain search is unavailable right now. Please try again.');

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)
            ->get(route('sites.domains.buy.search', ['site' => $site, 'q' => 'mybrand.com']))
            ->assertOk()
            ->assertSee('mybrand.com');
    }

    public function test_searches_with_no_available_results_show_an_empty_state(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([]);

        $this->actingAs($user)
            ->get(route('sites.domains.buy.search', ['site' => $site, 'q' => 'mybrand.com']))
            ->assertOk()
            ->assertSee('No available domains found for that search.');
    }

    public function test_other_users_cannot_search_or_buy_for_a_site(): void
    {
        $owner = User::factory()->create();
        $this->ensurePaidPlan($owner);
        $site = $this->makeSite($owner);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)
            ->get(route('sites.domains.buy.search', $site))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertForbidden();
    }

    public function test_search_requires_a_paid_plan(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->get(route('sites.domains.buy.search', ['site' => $site, 'q' => 'mybrand']))
            ->assertRedirect(route('billing.index'));
    }

    public function test_buying_an_available_domain_creates_an_order_and_pending_invoice(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertRedirect();

        $order = DomainOrder::query()->firstOrFail();

        $this->assertSame('mybrand.com', $order->domain);
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame(1500, $order->cost_cents);
        $this->assertSame(1950, $order->price_cents);
        $this->assertSame('EUR', $order->currency);

        $invoice = $order->invoice;

        $this->assertNotNull($invoice);
        $this->assertSame('pending', $invoice->status);
        $this->assertNull($invoice->plan_id);
        $this->assertSame('EUR', $invoice->currency);
        $this->assertSame(1950, $invoice->subtotal_cents);
        $this->assertTrue($invoice->isDomainOrder());
    }

    public function test_buying_redirects_to_the_domain_invoice_checkout(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)->post(route('sites.domains.buy', $site), [
            'domain' => 'mybrand.com',
            'price_cents' => 1950,
        ])->assertRedirect(route('billing.checkout.show', DomainOrder::query()->firstOrFail()->invoice));

        $order = DomainOrder::query()->firstOrFail();

        $this->assertSame($order->invoice_id, $order->invoice->id);
        $this->assertSame('Domain registration — mybrand.com', $order->invoice->description());
    }

    public function test_buying_the_same_domain_twice_reuses_the_pending_invoice(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)->post(route('sites.domains.buy', $site), [
            'domain' => 'mybrand.com',
            'price_cents' => 1950,
        ]);

        $order = DomainOrder::query()->firstOrFail();

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertRedirect(route('billing.checkout.show', $order->invoice));

        $this->assertSame(1, DomainOrder::query()->count());
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_buying_a_domain_used_by_another_site_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        Site::factory()->for($user)->create(['custom_domain' => 'mybrand.com']);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasErrors('domain');

        $this->assertSame(0, DomainOrder::query()->count());
    }

    public function test_buying_a_domain_with_a_stale_price_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1000])
            ->assertSessionHasErrors('domain');

        $this->assertSame(0, DomainOrder::query()->count());
    }

    public function test_unavailable_domains_cannot_be_bought(): void
    {
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([[
            'domain' => 'mybrand.com',
            'status' => 'taken',
            'title' => 'Transfer domain',
            'price' => 15,
            'display_name' => 'mybrand.com',
            'note' => '',
        ]]);

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasErrors('domain');

        $this->assertSame(0, DomainOrder::query()->count());
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_free_plan_cannot_buy_a_domain(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasErrors('domain');

        $this->assertSame(0, DomainOrder::query()->count());
    }

    public function test_paying_a_domain_invoice_marks_the_order_paid_without_changing_the_plan(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $plan = $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);
        $subscription = $user->subscription;

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950]);

        $order = DomainOrder::query()->firstOrFail();
        $invoice = $order->invoice;

        $paid = app(BillingService::class)->markPaid($invoice, 'BANK-123', 'manual');

        $this->assertTrue($paid);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);

        $this->assertSame($plan->id, $subscription->fresh()->plan_id);
        $this->assertSame('active', $subscription->fresh()->status);
    }

    public function test_sandbox_payment_marks_the_order_paid(): void
    {
        Mail::fake();

        Settings::set('payment_methods', json_encode(['manual' => true, 'sandbox' => true]));

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)->post(route('sites.domains.buy', $site), [
            'domain' => 'mybrand.com',
            'price_cents' => 1950,
        ]);

        $order = DomainOrder::query()->firstOrFail();

        $this->actingAs($user)
            ->post(route('billing.sandbox.pay', $order->invoice), ['outcome' => 'success'])
            ->assertRedirect(route('billing.index'));

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('paid', $order->invoice->fresh()->status);
    }

    public function test_admin_cannot_complete_an_unpaid_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = DomainOrder::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.complete', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_admin_cannot_cancel_a_completed_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = DomainOrder::factory()->completed()->create();

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.cancel', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_admin_domain_orders_page_lists_and_filters_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $paid = DomainOrder::factory()->paid()->create(['domain' => 'paid-brand.com']);
        $pending = DomainOrder::factory()->create(['domain' => 'pending-brand.com']);

        $this->actingAs($admin)
            ->get(route('admin.domain-orders.index'))
            ->assertOk()
            ->assertSee($paid->domain)
            ->assertSee($pending->domain);

        $this->actingAs($admin)
            ->get(route('admin.domain-orders.index', ['status' => DomainOrder::STATUS_PAID]))
            ->assertOk()
            ->assertSee($paid->domain)
            ->assertDontSee($pending->domain);
    }

    public function test_admin_can_complete_a_paid_order_and_attach_the_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $order = DomainOrder::factory()->paid()->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
            'domain' => 'mybrand.com',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.complete', $order))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('mybrand.com', $site->fresh()->custom_domain);
        $this->assertSame('pending_dns', $site->fresh()->domain_status);
        $this->assertNull($site->fresh()->domain_verified_at);
    }

    public function test_admin_cannot_complete_an_order_for_a_domain_used_by_another_site(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        Site::factory()->create([
            'user_id' => $user->id,
            'custom_domain' => 'mybrand.com',
        ]);

        $order = DomainOrder::factory()->paid()->create([
            'user_id' => $user->id,
            'site_id' => $site->id,
            'domain' => 'mybrand.com',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.complete', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertNull($site->fresh()->custom_domain);
    }

    public function test_admin_can_cancel_a_pending_order_and_void_its_invoice(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950]);

        $order = DomainOrder::query()->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.cancel', $order))
            ->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('void', $order->invoice->fresh()->status);
    }

    public function test_clients_cannot_open_admin_domain_orders(): void
    {
        $user = User::factory()->create(['role' => 'client']);

        $this->actingAs($user)->get(route('admin.domain-orders.index'))->assertForbidden();
    }

    public function test_two_buyers_cannot_reserve_the_same_domain(): void
    {
        Mail::fake();

        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->ensurePaidPlan($first);
        $this->ensurePaidPlan($second);
        $firstSite = $this->makeSite($first, 'first-shop');
        $secondSite = $this->makeSite($second, 'second-shop');

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($first)
            ->post(route('sites.domains.buy', $firstSite), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasNoErrors();

        $this->actingAs($second)
            ->post(route('sites.domains.buy', $secondSite), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasErrors('domain');

        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'mybrand.com',
            'site_id' => $firstSite->id,
            'status' => DomainClaim::STATUS_PURCHASED,
        ]);
        $this->assertSame(1, DomainOrder::query()->count());
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_buying_a_second_domain_keeps_the_connected_domain_reserved(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $this->ensurePaidPlan($user);
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->patch(route('sites.update', $site), [
                'name' => $site->name,
                'slug' => $site->slug,
                'custom_domain' => 'mysite.com',
            ])
            ->assertSessionHasNoErrors();

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($user)
            ->post(route('sites.domains.buy', $site), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'mysite.com',
            'site_id' => $site->id,
            'status' => DomainClaim::STATUS_PENDING,
        ]);
        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'mybrand.com',
            'site_id' => $site->id,
            'status' => DomainClaim::STATUS_PURCHASED,
        ]);
    }

    public function test_cancelling_an_order_releases_the_domain(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->ensurePaidPlan($first);
        $this->ensurePaidPlan($second);
        $firstSite = $this->makeSite($first, 'first-shop');
        $secondSite = $this->makeSite($second, 'second-shop');

        $this->fakeAvailability([$this->availableDomain('mybrand.com', 15)]);

        $this->actingAs($first)
            ->post(route('sites.domains.buy', $firstSite), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasNoErrors();

        $order = DomainOrder::query()->sole();

        $this->actingAs($admin)
            ->post(route('admin.domain-orders.cancel', $order))
            ->assertRedirect();

        $this->assertDatabaseMissing('domain_claims', ['domain' => 'mybrand.com']);

        $this->actingAs($second)
            ->post(route('sites.domains.buy', $secondSite), ['domain' => 'mybrand.com', 'price_cents' => 1950])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('domain_claims', [
            'domain' => 'mybrand.com',
            'site_id' => $secondSite->id,
            'status' => DomainClaim::STATUS_PURCHASED,
        ]);
        $this->assertSame(1, DomainOrder::query()->where('site_id', $secondSite->id)->count());
    }
}
