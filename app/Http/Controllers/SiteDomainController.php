<?php

namespace App\Http\Controllers;

use App\Models\DomainClaim;
use App\Models\DomainOrder;
use App\Models\Site;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Services\Domains\DomainAvailability;
use App\Services\Sites\DomainClaims;
use App\Services\Sites\DomainProvisioner;
use App\Services\Sites\DomainVerifier;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class SiteDomainController extends Controller
{
    public function __construct(
        private DomainVerifier $verifier,
        private DomainProvisioner $provisioner,
        private DomainAvailability $availability,
        private PlanAccess $access,
    ) {}

    public function buySearch(Request $request, Site $site): View|RedirectResponse
    {
        $this->authorize('update', $site);

        if (! auth()->user()->isAdmin() && ! $this->access->allowsCustomDomain($site->user)) {
            return redirect()
                ->route('billing.index')
                ->with('status', 'Custom domains are available on paid plans. Upgrade to buy a domain.');
        }

        $query = trim((string) $request->query('q', ''));
        $results = [];
        $error = null;

        if ($query !== '') {
            try {
                $results = $this->availability->search($query);
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }

            if ($results === [] && $error === null) {
                $error = 'No available domains found for that search.';
            }
        }

        return view('sites.domain-search', [
            'site' => $site,
            'query' => $query,
            'results' => $results,
            'error' => $error,
        ]);
    }

    public function buy(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! auth()->user()->isAdmin() && ! $this->access->allowsCustomDomain($site->user)) {
            return back()->withErrors(['domain' => 'Your plan does not include custom domains. Upgrade your plan to buy a domain.']);
        }

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'price_cents' => ['required', 'integer', 'min:1'],
        ]);

        $quote = $this->availability->quote($data['domain']);

        if (! $quote) {
            return back()->withErrors(['domain' => 'That domain is not available right now. Search again to see current options.']);
        }

        if ((int) $data['price_cents'] !== $quote['price_cents']) {
            return back()->withErrors(['domain' => 'The price for that domain changed. Search again to see current options.']);
        }

        $domain = $quote['domain'];

        if ($error = $this->verifier->invalidDomain($domain)) {
            return back()->withErrors(['domain' => $error]);
        }

        $existing = DomainOrder::query()
            ->where('user_id', $site->user_id)
            ->where('site_id', $site->id)
            ->where('domain', $domain)
            ->whereIn('status', [DomainOrder::STATUS_PENDING_PAYMENT, DomainOrder::STATUS_PAID])
            ->latest()
            ->first();

        if ($existing) {
            if ($existing->isAwaitingPayment() && $existing->invoice?->isPending()) {
                return redirect()
                    ->route('billing.checkout.show', $existing->invoice)
                    ->with('status', 'Your order for '.$domain.' is already awaiting payment.');
            }

            return back()->withErrors(['domain' => 'You already have an order for this domain.']);
        }

        $order = DB::transaction(function () use ($site, $quote) {
            app(DomainClaims::class)->claim(
                $site,
                $quote['domain'],
                DomainClaim::STATUS_PURCHASED,
                null,
                'domain',
            );

            if (Site::customDomainIsTaken($quote['domain'], $site->id)) {
                throw ValidationException::withMessages([
                    'domain' => 'That domain is already used by another website.',
                ]);
            }

            $order = DomainOrder::create([
                'user_id' => $site->user_id,
                'site_id' => $site->id,
                'domain' => $quote['domain'],
                'status' => DomainOrder::STATUS_PENDING_PAYMENT,
                'cost_cents' => $quote['cost_cents'],
                'price_cents' => $quote['price_cents'],
                'currency' => $quote['currency'],
            ]);

            app(BillingService::class)->createDomainInvoice($order);

            return $order->refresh();
        });

        Audit::record('domain.order_created', $order, [
            'domain' => $order->domain,
            'site_id' => $site->id,
            'price_cents' => $order->price_cents,
        ]);

        return redirect()
            ->route('billing.checkout.show', $order->invoice)
            ->with('status', 'Domain order created. Complete the payment to send it to our team.');
    }

    public function verify(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $site->custom_domain) {
            return back()->withErrors(['custom_domain' => 'Add a custom domain first.']);
        }

        $result = $this->verifier->verify($site);

        if (! $result['ok']) {
            $this->provisioner->markPending($site, (string) $result['error']);

            Audit::record('domain.verify_failed', $site, ['domain' => $site->custom_domain, 'error' => $result['error']]);

            return back()->withErrors(['custom_domain' => $result['error']]);
        }

        if (! app(DomainClaims::class)->markVerified($site, (string) $site->custom_domain)) {
            return back()->withErrors(['custom_domain' => 'That domain is reserved by another website.']);
        }

        $this->provisioner->markVerified($site, (string) $result['mode']);

        Audit::record('domain.verified', $site, ['domain' => $site->custom_domain, 'mode' => $result['mode']]);

        Log::info('Custom domain verified', [
            'site' => $site->id,
            'domain' => $site->custom_domain,
            'mode' => $result['mode'],
        ]);

        return back()->with('status', 'Domain verified. We are issuing the TLS certificate; this can take a few minutes.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $domain = $site->custom_domain;

        if (! $domain) {
            return back()->withErrors(['custom_domain' => 'There is no custom domain to detach.']);
        }

        $this->provisioner->forget($site);
        app(DomainClaims::class)->release($site, $domain, keepPurchased: true);

        Audit::record('domain.detached', $site, ['domain' => $domain]);

        return back()->with('status', 'Domain detached. '.$domain.' is no longer served for this site.');
    }
}
