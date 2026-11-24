<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function index(): View
    {
        return view('admin.billing.index', [
            'subscriptions' => Subscription::query()
                ->with(['user', 'plan'])
                ->latest()
                ->paginate(25, ['*'], 'subscriptions_page'),
            'invoices' => Invoice::query()
                ->with(['user', 'plan'])
                ->latest()
                ->paginate(25, ['*'], 'invoices_page'),
            'plans' => Plan::query()->orderBy('sort_order')->orderBy('id')->get(),
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            'graceDays' => app(PlanAccess::class)->graceDays(),
        ]);
    }

    public function recordPayment(Request $request, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'plan_id' => ['required', 'exists:plans,id'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'period_start' => ['nullable', 'date', 'required_with:period_end'],
            'period_end' => ['nullable', 'date', 'after:period_start'],
            'interval' => ['nullable', 'in:month,year'],
        ]);

        $user = User::findOrFail($data['user_id']);
        $plan = Plan::findOrFail($data['plan_id']);
        $interval = $data['interval'] ?? $plan->defaultInterval();

        if ($interval === 'month' && ! $plan->allowsMonthly()) {
            return back()->withInput()->withErrors(['interval' => 'That plan is billed yearly only.']);
        }

        if ($interval === 'year' && ! $plan->hasYearlyPrice()) {
            return back()->withInput()->withErrors(['interval' => 'That plan has no yearly price.']);
        }

        $invoice = $billing->recordPayment(
            $user,
            $plan,
            isset($data['amount']) ? (int) round(((float) $data['amount']) * 100) : null,
            $data['reference'] ?? null,
            isset($data['period_start']) ? Carbon::parse($data['period_start']) : null,
            isset($data['period_end']) ? Carbon::parse($data['period_end']) : null,
            $data['notes'] ?? null,
            $interval,
        );

        Audit::record('billing.payment_recorded', $invoice, ['user_id' => $user->id, 'amount_cents' => $invoice->amount_cents]);

        return back()->with('status', 'Payment recorded. Invoice '.$invoice->number.' is paid.');
    }

    public function markPaid(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $billing->markPaid($invoice, $data['reference'] ?? null)) {
            return back()->withErrors(['invoice' => 'Only pending invoices can be marked as paid.']);
        }

        Audit::record('billing.invoice_paid', $invoice, ['number' => $invoice->number, 'reference' => $data['reference'] ?? null]);

        return back()->with('status', 'Invoice '.$invoice->number.' marked as paid.');
    }

    public function void(Invoice $invoice, BillingService $billing): RedirectResponse
    {
        if (! $billing->void($invoice)) {
            return back()->withErrors(['invoice' => 'Only pending invoices can be voided.']);
        }

        Audit::record('billing.invoice_voided', $invoice);

        return back()->with('status', 'Invoice '.$invoice->number.' voided.');
    }

    public function cancel(User $user, BillingService $billing): RedirectResponse
    {
        $billing->cancel($user);

        Audit::record('billing.subscription_cancelled', $user);

        return back()->with('status', $user->name.' will not renew at the end of the period.');
    }

    public function resume(User $user, BillingService $billing): RedirectResponse
    {
        $billing->resume($user);

        Audit::record('billing.subscription_resumed', $user);

        return back()->with('status', $user->name.' will renew as usual.');
    }

    public function downgrade(User $user, BillingService $billing): RedirectResponse
    {
        $billing->downgradeToFree($user);

        Audit::record('billing.subscription_downgraded', $user);

        return back()->with('status', $user->name.' moved to the free plan.');
    }
}
