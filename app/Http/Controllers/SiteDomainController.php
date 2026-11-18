<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Sites\DomainVerifier;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

class SiteDomainController extends Controller
{
    public function __construct(private DomainVerifier $verifier) {}

    public function verify(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $site->custom_domain) {
            return back()->withErrors(['custom_domain' => 'Add a custom domain first.']);
        }

        $result = $this->verifier->verify($site);

        if (! $result['ok']) {
            $site->forceFill([
                'domain_status' => 'pending_dns',
                'domain_error' => $result['error'],
                'domain_checked_at' => now(),
            ])->save();

            Audit::record('domain.verify_failed', $site, ['domain' => $site->custom_domain, 'error' => $result['error']]);

            return back()->withErrors(['custom_domain' => $result['error']]);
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

        Audit::record('domain.verified', $site, ['domain' => $site->custom_domain, 'mode' => $result['mode']]);

        Log::info('Custom domain verified', [
            'site' => $site->id,
            'domain' => $site->custom_domain,
            'mode' => $result['mode'],
        ]);

        return back()->with('status', 'Domain verified. Add it as an alias in cPanel, then activate it in Admin → Domains.');
    }
}
