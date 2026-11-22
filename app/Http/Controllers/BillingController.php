<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\PaymentGateways;
use App\Services\Sites\UserStorage;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        $paymentMethods = $this->gateways->enabled();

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
        ]);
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

        $interval = $data['interval'] ?? 'month';

        if ($plan->isFree()) {
            $billing->downgradeToFree($request->user());

            return back()->with('status', 'You are now on the '.$plan->name.' plan.');
        }

        if ($interval === 'year' && ! $plan->hasYearlyPrice()) {
            return back()->withErrors(['interval' => 'Yearly billing is not available for this plan.']);
        }

        $methods = $this->gateways->enabled();

        if ($methods === []) {
            return back()->withErrors(['method' => 'No payment methods are available right now. Please contact support.']);
        }

        $invoice = $billing->requestUpgrade($request->user(), $plan, $interval);
        $keys = array_keys($methods);

        if (count($keys) === 1) {
            return $this->redirectToPayment($keys[0], $invoice);
        }

        return redirect()->route('billing.checkout.show', $invoice);
    }

    public function checkout(Invoice $invoice): View|RedirectResponse
    {
        $this->authorize('view', $invoice);

        if (! $invoice->isPending()) {
            return redirect()
                ->route('billing.index')
                ->withErrors(['method' => 'This invoice is no longer awaiting payment.']);
        }

        $invoice->loadMissing(['plan', 'user']);

        return view('billing.checkout', [
            'invoice' => $invoice,
            'methods' => $this->gateways->enabled(),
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

        if (! $this->gateways->isEnabled($data['method'])) {
            return back()->withErrors(['method' => 'That payment method is not available.']);
        }

        return $this->redirectToPayment($data['method'], $invoice);
    }

    public function sandbox(Invoice $invoice): View|RedirectResponse
    {
        $this->authorize('view', $invoice);
        abort_unless($this->gateways->isEnabled(SandboxGateway::KEY), 404);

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
        abort_unless($this->gateways->isEnabled(SandboxGateway::KEY), 404);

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

        abort_unless($gateway && $this->gateways->isEnabled($method), 404);

        try {
            return redirect()->to($gateway->checkoutUrl($invoice));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['method' => $e->getMessage()]);
        }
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
