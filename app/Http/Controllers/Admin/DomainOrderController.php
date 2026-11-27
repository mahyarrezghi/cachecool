<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DomainClaim;
use App\Models\DomainOrder;
use App\Models\Site;
use App\Services\Billing\BillingService;
use App\Services\Sites\DomainClaims;
use App\Services\Sites\DomainVerifier;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DomainOrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status');

        if (! array_key_exists($status, DomainOrder::statuses())) {
            $status = '';
        }

        $orders = DomainOrder::query()
            ->with(['user', 'site', 'invoice', 'renewalOf'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByRaw("case status when 'paid' then 0 when 'pending_payment' then 1 when 'completed' then 2 else 3 end")
            ->latest()
            ->paginate(50)
            ->withQueryString();

        return view('admin.domain-orders', [
            'orders' => $orders,
            'status' => $status,
        ]);
    }

    public function complete(DomainOrder $order, DomainVerifier $verifier): RedirectResponse
    {
        if (! $order->isPaid()) {
            return back()->withErrors(['order' => 'Only paid orders can be completed.']);
        }

        $order->loadMissing('site');

        if (! $order->isRenewal() && $order->site) {
            $domain = $order->domain;

            if ($error = $verifier->invalidDomain($domain)) {
                return back()->withErrors(['order' => $error]);
            }

            DB::transaction(function () use ($order, $domain) {
                $previous = $order->site->custom_domain;

                app(DomainClaims::class)->claim(
                    $order->site,
                    $domain,
                    DomainClaim::STATUS_PURCHASED,
                    null,
                    'order',
                );

                if (Site::customDomainIsTaken($domain, $order->site->id)) {
                    throw ValidationException::withMessages([
                        'order' => 'That domain is already used by another website.',
                    ]);
                }

                $order->site->forceFill([
                    'custom_domain' => $domain,
                    'domain_verified_at' => null,
                    'domain_status' => 'pending_dns',
                    'domain_verification_mode' => null,
                    'domain_error' => null,
                    'domain_checked_at' => null,
                    'domain_provisioned_at' => null,
                    'tls_provisioned_at' => null,
                    'cpanel_alias' => null,
                ])->save();

                app(DomainClaims::class)->release($order->site, $previous, keepPurchased: true);
            });
        }

        $order->markCompleted();

        Audit::record($order->isRenewal() ? 'domain.order_renewed' : 'domain.order_completed', $order, [
            'domain' => $order->domain,
            'site_id' => $order->site_id,
        ]);

        $message = $order->isRenewal()
            ? $order->domain.' renewed for another year.'
            : $order->domain.' marked as registered and attached to the website.';

        return back()->with('status', $message);
    }

    public function cancel(DomainOrder $order, BillingService $billing): RedirectResponse
    {
        if ($order->isCompleted()) {
            return back()->withErrors(['order' => 'Completed orders cannot be cancelled.']);
        }

        $order->loadMissing('invoice');

        if ($order->invoice?->isPending()) {
            $billing->void($order->invoice);
        }

        if (! $order->isRenewal()) {
            app(DomainClaims::class)->releaseForOrder($order);
        }

        $order->markCancelled();

        Audit::record('domain.order_cancelled', $order, ['domain' => $order->domain]);

        return back()->with('status', 'Domain order cancelled.');
    }
}
