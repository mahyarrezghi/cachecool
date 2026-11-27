<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\Site;
use App\Services\Billing\PlanAccess;
use App\Services\Sites\MainSite;
use App\Services\Sites\SiteLocator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class TenantFormController extends Controller
{
    public function store(Request $request, SiteLocator $locator, PlanAccess $access, MainSite $mainSite): RedirectResponse
    {
        $host = strtolower($request->getHost());
        $site = $locator->locate($request);

        if (! $site && $host === strtolower(Site::appHost())) {
            $site = $mainSite->enabledSite();
        }

        abort_if(! $site, 404);

        $this->ensureSameOrigin($request, $host);

        $customDomain = $host !== strtolower(Site::appHost())
            && $host !== strtolower($site->slug.'.'.Site::baseDomain());

        if (! $access->siteCanServe($site, $customDomain) || ($customDomain && ! $site->domain_verified_at)) {
            abort(404);
        }

        $pagePath = $this->pagePath($site, (string) $request->input('_cc_page', '/'));
        $target = $pagePath === '/' ? '/?sent=1' : $pagePath.'?sent=1';
        $formId = mb_substr((string) $request->input('_cc_form', ''), 0, 60);

        if ($formId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $formId)) {
            $target .= (str_contains($target, '?') ? '&' : '?').'form='.rawurlencode($formId);
        }

        if (trim((string) $request->input('_cc_hp')) !== '') {
            return redirect($target);
        }

        $key = 'contact-form:'.$site->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return redirect($pagePath);
        }

        RateLimiter::hit($key, 60);

        $data = $this->payload($request);

        if ($data === []) {
            return redirect($pagePath);
        }

        foreach ($data as $field => $value) {
            if (str_contains(strtolower($field), 'email') && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return redirect($pagePath);
            }
        }

        $submission = $site->submissions()->create([
            'page_path' => $pagePath,
            'data' => $data,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);

        if ($site->contactEmailIsVerified()) {
            try {
                Mail::to($site->contact_email)->queue((new ContactFormMail($site, $submission))->afterCommit());
            } catch (\Throwable $e) {
                Log::error('Could not send contact form email', [
                    'site' => $site->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect($target);
    }

    /**
     * Cached pages carry no CSRF token, so require proof the post came from
     * the page itself. Browsers send Origin on form posts; older clients fall
     * back to Referer.
     */
    private function ensureSameOrigin(Request $request, string $host): void
    {
        $origin = $request->headers->get('origin') ?: $request->headers->get('referer');
        $originHost = is_string($origin) ? parse_url($origin, PHP_URL_HOST) : null;

        abort_if(! is_string($originHost) || strtolower($originHost) !== $host, 403);
    }

    private function pagePath(Site $site, string $input): string
    {
        $path = '/'.ltrim($input, '/');

        if (strlen($path) > 255 || str_contains($path, '..')) {
            return '/';
        }

        if ($path !== '/' && ! $site->pages()->where('path', $path)->exists()) {
            return '/';
        }

        return $path;
    }

    /**
     * @return array<string, string>
     */
    private function payload(Request $request): array
    {
        $data = [];
        $bytes = 0;

        foreach ($request->except(['_token', '_cc_page', '_cc_redirect', '_cc_hp', '_cc_form']) as $field => $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            $data[mb_substr((string) $field, 0, 100)] = mb_substr($value, 0, 2000);
            $bytes += strlen($value);

            if (count($data) >= 30 || $bytes > 20000) {
                return [];
            }
        }

        return $data;
    }
}
