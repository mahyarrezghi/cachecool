<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(private PlanAccess $access) {}

    public function index(): View
    {
        $user = auth()->user();
        app(BillingService::class)->startFree($user);
        $user->refresh()->loadMissing('subscription.plan');

        $invoices = $user->invoices()->with('plan')->latest()->paginate(25);

        return view('billing.index', [
            'subscription' => $user->subscription,
            'currentInterval' => $user->subscription?->interval,
            'plan' => $this->access->effectivePlan($user),
            'usage' => $this->access->usage($user),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
            'invoices' => $invoices,
            'pendingInvoice' => $invoices->getCollection()->firstWhere('status', 'pending'),
            'instructions' => Settings::get('billing_instructions'),
            'company' => Settings::get('billing_company'),
            'graceDays' => $this->access->graceDays(),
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

        $invoice = $billing->requestUpgrade($request->user(), $plan, $interval);

        return redirect()
            ->route('billing.index')
            ->with('status', 'Invoice '.$invoice->number.' created. Follow the payment instructions to activate the '.$plan->name.' plan ('.$invoice->intervalLabel().').');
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
