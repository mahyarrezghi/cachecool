<?php

namespace App\Http\Controllers;

use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SiteDomainController extends Controller
{
    public function verify(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $site->custom_domain) {
            return back()->withErrors(['custom_domain' => 'Add a custom domain first.']);
        }

        $token = $site->verificationToken();
        $verified = false;

        try {
            $response = Http::timeout(8)
                ->withOptions(['allow_redirects' => true])
                ->get('http://'.$site->custom_domain.'/.well-known/cachecool/'.$token);

            $verified = $response->ok() && trim($response->body()) === $token;
        } catch (\Throwable $e) {
            Log::info('Domain verification request failed', [
                'domain' => $site->custom_domain,
                'error' => $e->getMessage(),
            ]);
        }

        if (! $verified && config('sites.server_ip')) {
            $resolved = gethostbyname($site->custom_domain);
            $verified = $resolved === config('sites.server_ip');
        }

        if (! $verified) {
            return back()->withErrors([
                'custom_domain' => 'We could not verify the domain yet. Make sure the DNS record points to this server and the domain is added in cPanel, then try again in a few minutes.',
            ]);
        }

        $site->forceFill(['domain_verified_at' => now()])->save();

        return back()->with('status', 'Domain verified. Your site is now available on '.$site->custom_domain.'.');
    }
}
