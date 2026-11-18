<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\Sites\DomainVerifier;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DomainController extends Controller
{
    public function index(): View
    {
        return view('admin.domains', [
            'sites' => Site::query()
                ->with('user')
                ->whereNotNull('custom_domain')
                ->orderByRaw("case domain_status when 'awaiting_alias' then 0 when 'awaiting_tls' then 1 when 'pending_dns' then 2 when 'active' then 3 else 4 end")
                ->orderBy('custom_domain')
                ->paginate(50),
        ]);
    }

    public function retry(Site $site, DomainVerifier $verifier): RedirectResponse
    {
        $result = $verifier->verify($site);

        if (! $result['ok']) {
            $site->forceFill([
                'domain_status' => 'pending_dns',
                'domain_error' => $result['error'],
                'domain_checked_at' => now(),
            ])->save();

            return back()->withErrors(['domain' => $result['error']]);
        }

        $site->forceFill([
            'domain_status' => 'awaiting_alias',
            'domain_verification_mode' => $result['mode'],
            'domain_error' => null,
            'domain_checked_at' => now(),
            'domain_verified_at' => now(),
            'domain_provisioned_at' => null,
            'tls_provisioned_at' => null,
        ])->save();

        Audit::record('domain.retry_verified', $site, ['domain' => $site->custom_domain, 'mode' => $result['mode']]);

        return back()->with('status', 'DNS verified. Add it as an alias in cPanel, then mark the alias created.');
    }

    public function markAlias(Site $site): RedirectResponse
    {
        if (! $site->custom_domain || ! $site->domain_verified_at) {
            return back()->withErrors(['domain' => 'Verify the domain before marking the alias created.']);
        }

        $site->forceFill([
            'domain_status' => 'awaiting_tls',
            'domain_provisioned_at' => now(),
            'domain_error' => null,
        ])->save();

        Audit::record('domain.alias_created', $site, ['domain' => $site->custom_domain]);

        return back()->with('status', 'Alias marked as created. Run AutoSSL, then wait for the TLS check.');
    }

    public function activate(Site $site): RedirectResponse
    {
        if (! $site->custom_domain || ! $site->domain_verified_at) {
            return back()->withErrors(['domain' => 'Verify the domain before activating it.']);
        }

        $site->forceFill([
            'domain_status' => 'active',
            'domain_provisioned_at' => $site->domain_provisioned_at ?? now(),
            'tls_provisioned_at' => now(),
            'domain_error' => null,
            'domain_checked_at' => now(),
        ])->save();

        Audit::record('domain.activated', $site, ['domain' => $site->custom_domain]);

        return back()->with('status', 'Domain activated.');
    }

    public function remove(Site $site): RedirectResponse
    {
        $site->forceFill([
            'custom_domain' => null,
            'domain_verified_at' => null,
            'domain_status' => 'none',
            'domain_verification_mode' => null,
            'domain_error' => null,
            'domain_checked_at' => null,
            'domain_provisioned_at' => null,
            'tls_provisioned_at' => null,
            'cpanel_alias' => null,
        ])->save();

        Audit::record('domain.removed', $site, ['domain' => $site->custom_domain]);

        return back()->with('status', 'Domain removed. Remove the alias in cPanel as well.');
    }
}
