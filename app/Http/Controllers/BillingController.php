<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Services\Payments\DeferredCheckoutGateway;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\PaymentGateways;
use App\Services\Sites\UserStorage;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(
        private PlanAccess $access,
        private PaymentGateways $gateways,
    ) {}

    public function index(UserStorage $storage): View
    {
        $user = auth()->user();
        app(BillingService::class)->startFree($user);
        $user->refresh()->loadMissing('subscription.plan');

        $invoices = $user->invoices()->with('plan')->latest()->paginate(25);
        $paymentMethods = $this->gateways->enabled($user);

        return view('billing.index', [
            'subscription' => $user->subscription,
            'currentInterval' => $user->subscription?->interval,
            'plan' => $this->access->effectivePlan($user),
            'usage' => $this->access->usage($user),
            'storageUsage' => $storage->siteUsage($user),
            'ticketStorageUsage' => $storage->ticketUsage($user),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
            'invoices' => $invoices,
            'pendingInvoice' => $invoices->getCollection()->firstWhere('status', 'pending'),
            'instructions' => Settings::get('billing_instructions'),
            'company' => Settings::get('billing_company'),
            'graceDays' => $this->access->graceDays(),
            'paymentMethods' => $paymentMethods,
            'hasGatewayMethods' => collect($paymentMethods)->keys()->contains(fn (string $key) => $key !== PaymentGateways::MANUAL),
            'manualEnabled' => $this->gateways->isEnabled(PaymentGateways::MANUAL),
            'billingDetailsRequired' => $this->billingGatedMethods($user)->isNotEmpty(),
        ]);
    }

    public function editDetails(Request $request): View
    {
        return view('billing.details', [
            'user' => $request->user(),
            'countries' => config('countries', []),
        ]);
    }

    public function updateDetails(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'billing_name' => ['required', 'string', 'max:255'],
            'billing_company' => ['nullable', 'string', 'max:255'],
            'billing_vat_id' => ['nullable', 'string', 'max:60'],
            'billing_address_line1' => ['required', 'string', 'max:255'],
            'billing_address_line2' => ['nullable', 'string', 'max:255'],
            'billing_city' => ['required', 'string', 'max:120'],
            'billing_postal_code' => ['required', 'string', 'max:32'],
            'billing_country' => ['required', 'string', 'size:2', Rule::in(array_keys((array) config('countries', [])))],
        ]);

        $data['billing_country'] = strtoupper($data['billing_country']);

        $request->user()->update($data);

        return redirect()
            ->route('billing.index')
            ->with('status', 'Billing details saved.');
    }

    public function pricing(): View
    {
        return view('billing.pricing', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function subscribe(Request $request, Plan $plan, BillingService $billing): RedirectResponse
    {
        abort_unless($plan->is_active, 404);

        $data = $request->validate([
            'interval' => ['nullable', 'in:month,year'],
        ]);

        $interval = $data['interval'] ?? $plan->defaultInterval();

        if ($plan->isFree()) {
            $billing->downgradeToFree($request->user());

            return back()->with('status', 'You are now on the '.$plan->name.' plan.');
        }

        if ($interval === 'month' && ! $plan->allowsMonthly()) {
            return back()->withErrors(['interval' => 'This plan is billed yearly only.']);
        }

        if ($interval === 'year' && ! $plan->hasYearlyPrice()) {
            return back()->withErrors(['interval' => 'Yearly billing is not available for this plan.']);
        }

        $methods = $this->gateways->enabled($request->user());

        if ($methods === []) {
            if ($this->billingGatedMethods($request->user())->isNotEmpty()) {
                return redirect()
                    ->route('billing.details.edit')
                    ->with('status', 'Add your billing details to continue to payment.');
            }

            return back()->withErrors(['method' => 'No payment methods are available right now. Please contact support.']);
        }

        $invoice = $billing->requestUpgrade($request->user(), $plan, $interval);

        if (! $invoice) {
            return back()->withErrors(['method' => 'That plan could not be invoiced.']);
        }

        if ($invoice->isPending() && $invoice->amount_cents === 0) {
            $billing->markPaid($invoice, 'DISCOUNT-'.$invoice->number, 'discount');

            return redirect()
                ->route('billing.index')
                ->with('status', 'Your plan is now active.');
        }

        return redirect()->route('billing.checkout.show', $invoice);
    }

    public function applyDiscount(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $this->authorize('view', $invoice);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
        ]);

        $invoice = $billing->applyDiscount($invoice, $data['code'], $request->user());

        if ($invoice->isPaid()) {
            return redirect()
                ->route('billing.index')
                ->with('status', 'Discount applied. Your plan is now active.');
        }

        return back()->with('status', 'Discount code applied.');
    }

    public function removeDiscount(Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $this->authorize('view', $invoice);

        $billing->removeDiscount($invoice);

        return back()->with('status', 'Discount code removed.');
    }

    public function checkout(Request $request, Invoice $invoice): View|RedirectResponse
    {
        $this->authorize('view', $invoice);

        if (! $invoice->isPending()) {
            return redirect()
                ->route('billing.index')
                ->withErrors(['method' => 'This invoice is no longer awaiting payment.']);
        }

        $invoice->loadMissing(['plan', 'user']);
        $user = $request->user();

        return view('billing.checkout', [
            'invoice' => $invoice,
            'methods' => $this->gateways->enabled($user),
            'billingGated' => $this->billingGatedMethods($user),
        ]);
    }

    public function startCheckout(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('view', $invoice);

        $data = $request->validate([
            'method' => ['required', 'string'],
        ]);

        if (! $invoice->isPending()) {
            return redirect()
                ->route('billing.index')
                ->withErrors(['method' => 'This invoice is no longer awaiting payment.']);
        }

        if (! $this->gateways->isEnabled($data['method'], $request->user())) {
            return back()->withErrors(['method' => 'That payment method is not available.']);
        }

        return $this->redirectToPayment($data['method'], $invoice);
    }

    public function sandbox(Request $request, Invoice $invoice): View|RedirectResponse
    {
        $this->authorize('view', $invoice);
        abort_unless($this->gateways->isEnabled(SandboxGateway::KEY, $request->user()), 404);

        if (! $invoice->isPending()) {
            return redirect()
                ->route('billing.index')
                ->withErrors(['sandbox' => 'This invoice is no longer awaiting payment.']);
        }

        $invoice->loadMissing(['plan', 'user']);

        return view('billing.sandbox', ['invoice' => $invoice]);
    }

    public function sandboxPay(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $this->authorize('view', $invoice);
        abort_unless($this->gateways->isEnabled(SandboxGateway::KEY, $request->user()), 404);

        $data = $request->validate([
            'outcome' => ['required', 'in:success,failure'],
        ]);

        if (! $invoice->isPending()) {
            return back()->withErrors(['sandbox' => 'This invoice is no longer awaiting payment.']);
        }

        if ($data['outcome'] === 'failure') {
            return back()->withErrors(['sandbox' => 'Sandbox payment failed. The invoice is still pending.']);
        }

        $reference = 'SBX-'.Str::upper(Str::random(10));

        if (! $billing->markPaid($invoice, $reference, SandboxGateway::KEY)) {
            return back()->withErrors(['sandbox' => 'This invoice is no longer awaiting payment.']);
        }

        return redirect()
            ->route('billing.index')
            ->with('status', $invoice->isDomainOrder()
                ? 'Sandbox payment approved. Your domain order is now paid.'
                : 'Sandbox payment approved. Your plan is now active.');
    }

    private function redirectToPayment(string $method, Invoice $invoice): RedirectResponse
    {
        if ($method === PaymentGateways::MANUAL) {
            return redirect()
                ->route('billing.index')
                ->with('status', 'Invoice '.$invoice->number.' created. Follow the payment instructions to complete '.$invoice->description().' ('.$invoice->intervalLabel().').');
        }

        $gateway = $this->gateways->find($method);

        abort_unless($gateway && $this->gateways->isEnabled($method, $invoice->user), 404);

        if ($gateway instanceof DeferredCheckoutGateway) {
            return redirect()->route('billing.gateway', ['invoice' => $invoice, 'method' => $method]);
        }

        try {
            return redirect()->to($gateway->checkoutUrl($invoice));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['method' => $e->getMessage()]);
        }
    }

    /**
     * Connector page for gateways that resolve their checkout URL over an
     * external API. Keeps a slow upstream from blocking the checkout button.
     */
    public function gateway(Invoice $invoice, string $method): View|RedirectResponse
    {
        $this->authorize('view', $invoice);

        $gateway = $this->gateways->find($method);

        abort_unless(
            $gateway instanceof DeferredCheckoutGateway
                && $this->gateways->isEnabled($method, auth()->user()),
            404,
        );

        if (! $invoice->isPending()) {
            return redirect()
                ->route('billing.index')
                ->withErrors(['method' => 'This invoice is no longer awaiting payment.']);
        }

        $invoice->loadMissing('plan');

        return view('billing.gateway', [
            'invoice' => $invoice,
            'method' => $method,
            'gateway' => $gateway,
        ]);
    }

    public function gatewayUrl(Request $request, Invoice $invoice, string $method): JsonResponse
    {
        $this->authorize('view', $invoice);

        if (! $invoice->isPending()) {
            return response()->json(['error' => 'This invoice is no longer awaiting payment.'], 422);
        }

        if (! $this->gateways->isEnabled($method, $request->user())) {
            return response()->json(['error' => 'That payment method is not available.'], 422);
        }

        $gateway = $this->gateways->find($method);

        if (! $gateway) {
            return response()->json(['error' => 'That payment method is not available.'], 422);
        }

        try {
            return response()->json(['url' => $gateway->checkoutUrl($invoice)]);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::warning('Payment gateway checkout failed', [
                'invoice' => $invoice->id,
                'method' => $method,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'This payment method is temporarily unavailable.'], 422);
        }
    }

    /**
     * Methods that are available except for missing billing details.
     *
     * @return Collection<string, array<string, mixed>>
     */
    private function billingGatedMethods(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        return collect($this->gateways->methods())
            ->filter(fn (array $method, string $key) => $key !== PaymentGateways::MANUAL
                && $method['enabled']
                && $this->gateways->unavailableReason($key, $user) === 'billing');
    }

    public function cancel(Request $request, BillingService $billing): RedirectResponse
    {
        $billing->cancel($request->user());

        return back()->with('status', 'Your plan will not renew. Access continues until the end of the current period.');
    }

    public function resume(Request $request, BillingService $billing): RedirectResponse
    {
        $billing->resume($request->user());

        return back()->with('status', 'Your plan will renew as usual.');
    }

    public function invoice(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);

        $invoice->loadMissing(['plan', 'user']);

        return view('billing.invoice', [
            'invoice' => $invoice,
            'company' => Settings::get('billing_company'),
        ]);
    }
}
