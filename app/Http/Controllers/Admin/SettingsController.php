<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CronRun;
use App\Models\Site;
use App\Services\Payments\PaymentGateways;
use App\Services\Sites\ImageOptimizer;
use App\Services\Sites\MainSite;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use App\Support\Branding;
use App\Support\CronTokens;
use App\Support\LegalDocuments;
use App\Support\Settings;
use Illuminate\Http\File;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(StaticPageCache $cache, TemplateRepository $templates, MainSite $mainSite, PaymentGateways $gateways): View
    {
        $cacheSites = Site::query()
            ->with('user')
            ->withCount(['pages as published_pages_count' => fn ($query) => $query->where('is_published', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (Site $site) => [
                'site' => $site,
                'stats' => $cache->statsFor($site),
                'published' => (int) $site->published_pages_count,
            ]);

        $lastRuns = CronRun::query()
            ->whereIn('task', array_keys((array) config('cron.tasks', [])))
            ->latest('id')
            ->get()
            ->unique('task')
            ->keyBy('task');

        $cronTasks = collect((array) config('cron.tasks', []))->map(function (array $task, string $key) use ($lastRuns): array {
            return [
                'key' => $key,
                'label' => (string) ($task['label'] ?? $key),
                'description' => (string) ($task['description'] ?? ''),
                'url' => route('cron.run', ['token' => CronTokens::tokenFor($key)]),
                'last_run' => $lastRuns->get($key),
            ];
        })->values();

        return view('admin.settings', [
            'sitesDomain' => Site::baseDomain(),
            'reservedSubdomains' => Site::reservedSubdomains(),
            'cacheSites' => $cacheSites,
            'cacheTotals' => $cache->totals(),
            'cacheEnabled' => $cache->enabled(),
            'cacheMaxAge' => $cache->maxAge(),
            'cronTasks' => $cronTasks,
            'billingGraceDays' => (int) (Settings::get('billing_grace_days') ?? config('billing.grace_days', 7)),
            'billingReminderDays' => (int) (Settings::get('billing_reminder_days') ?? config('billing.reminder_days', 3)),
            'billingInstructions' => (string) (Settings::get('billing_instructions') ?? ''),
            'billingCompany' => (string) (Settings::get('billing_company') ?? ''),
            'billingTaxPercent' => (float) (Settings::get('billing_tax_percent') ?? 0),
            'paymentMethods' => $gateways->methods(),
            'countries' => config('countries', []),
            'appName' => Branding::name(),
            'logoUrl' => Branding::logoUrl(),
            'templates' => collect($templates->all()),
            'mainSite' => $mainSite->site(),
            'mainSiteEnabled' => $mainSite->isEnabled(),
            'ticketAutoCloseEnabled' => Settings::get('ticket_auto_close_enabled', '1') !== '0',
            'ticketAutoCloseDays' => max(1, (int) (Settings::get('ticket_auto_close_days') ?: 5)),
            'legalTermsVersion' => (string) (Settings::get('legal_terms_version') ?? ''),
            'legalEffectiveDate' => (string) (Settings::get('legal_effective_date') ?? ''),
            'legalContactEmail' => (string) (Settings::get('legal_contact_email') ?? ''),
            'legalJurisdiction' => (string) (Settings::get('legal_jurisdiction') ?? ''),
            'legalCompanyName' => (string) (Settings::get('legal_company_name') ?? ''),
            'legalTermsContent' => LegalDocuments::markdown(LegalDocuments::TERMS),
            'legalPrivacyContent' => LegalDocuments::markdown(LegalDocuments::PRIVACY),
            'legalCookiesContent' => LegalDocuments::markdown(LegalDocuments::COOKIES),
            'retentionFormSubmissionsDays' => (int) (Settings::get('retention_form_submissions_days') ?? 365),
            'retentionClosedTicketsDays' => (int) (Settings::get('retention_closed_tickets_days') ?? 730),
            'retentionActivityLogsDays' => (int) (Settings::get('retention_activity_logs_days') ?? 365),
            'retentionCronRunsDays' => (int) (Settings::get('retention_cron_runs_days') ?? 90),
            'retentionFailedJobsDays' => (int) (Settings::get('retention_failed_jobs_days') ?? 30),
        ]);
    }

    public function updateMainSite(Request $request, MainSite $mainSite, TemplateRepository $templates): RedirectResponse
    {
        $data = $request->validate([
            'template' => ['nullable', 'string'],
            '_cc_reset' => ['nullable', 'boolean'],
        ]);

        $slug = $data['template'] ?: null;

        if ($slug === null) {
            $mainSite->disable();

            return $this->mainSiteRedirect('Main site disabled. Its content is kept.');
        }

        if (! $templates->exists($slug)) {
            return back()->withInput()->withErrors(['template' => 'That template is not available.']);
        }

        $existing = $mainSite->site();
        $changing = $existing && $existing->template_slug !== $slug;

        if ($changing && ! $request->boolean('_cc_reset')) {
            return back()->withInput()->withErrors([
                '_cc_reset' => 'Confirm that existing main-site pages and content will be replaced.',
            ]);
        }

        $mainSite->useTemplate($slug, $request->user());

        return $this->mainSiteRedirect($changing
            ? 'Main site template changed. Pages and content were reset.'
            : 'Main site saved. You can now edit its content.');
    }

    private function mainSiteRedirect(string $message): RedirectResponse
    {
        return redirect()
            ->to(route('admin.settings.edit').'#main-site')
            ->with('status', $message);
    }

    public function updateBranding(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:80'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        Settings::set('app_name', trim($data['app_name']));

        $currentLogo = Settings::get('app_logo');
        $newLogo = null;

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $optimized = config('sites.image_optimize', true)
                ? app(ImageOptimizer::class)->optimize($file->getRealPath())
                : null;

            try {
                $newLogo = $optimized
                    ? Storage::disk('public')->putFile('branding', new File($optimized))
                    : $file->store('branding', 'public');

                $newLogo = is_string($newLogo) ? $newLogo : null;
            } finally {
                if ($optimized) {
                    @unlink($optimized);
                }
            }
        }

        if ($newLogo || $request->boolean('remove_logo')) {
            if (is_string($currentLogo) && $currentLogo !== '') {
                Storage::disk('public')->delete($currentLogo);
            }

            Settings::set('app_logo', $newLogo);
        }

        app(StaticPageCache::class)->forgetAll();

        return redirect()
            ->to(route('admin.settings.edit').'#branding')
            ->with('status', 'Branding saved.');
    }

    public function updateBilling(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'billing_grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing_reminder_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing_tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'billing_instructions' => ['nullable', 'string', 'max:5000'],
            'billing_company' => ['nullable', 'string', 'max:255'],
        ]);

        Settings::set('billing_grace_days', (string) $data['billing_grace_days']);
        Settings::set('billing_reminder_days', (string) $data['billing_reminder_days']);
        Settings::set('billing_tax_percent', (string) round((float) ($data['billing_tax_percent'] ?? 0), 2));
        Settings::set('billing_instructions', ($data['billing_instructions'] ?? null) ?: null);
        Settings::set('billing_company', ($data['billing_company'] ?? null) ?: null);

        app(StaticPageCache::class)->forgetAll();

        return redirect()
            ->to(route('admin.settings.edit').'#billing')
            ->with('status', 'Billing settings saved.');
    }

    public function updatePaymentMethods(Request $request, PaymentGateways $gateways): RedirectResponse
    {
        $countryCodes = array_keys((array) config('countries', []));

        $data = $request->validate([
            'methods' => ['nullable', 'array'],
            'methods.*' => ['string', Rule::in(array_keys($gateways->methods()))],
            'requires_billing' => ['nullable', 'array'],
            'requires_billing.*' => ['boolean'],
            'blocked_countries' => ['nullable', 'array'],
            'blocked_countries.*' => ['array'],
            'blocked_countries.*.*' => ['string', Rule::in($countryCodes)],
        ]);

        $selected = array_map('strval', (array) ($data['methods'] ?? []));
        $enabled = [];
        $requiresBilling = [];
        $blockedCountries = [];

        foreach (array_keys($gateways->methods()) as $key) {
            $enabled[$key] = in_array($key, $selected, true);
        }

        foreach (array_keys($gateways->gateways()) as $key) {
            $requiresBilling[$key] = $request->boolean('requires_billing.'.$key);
            $blockedCountries[$key] = array_values(array_unique(array_map(
                'strtoupper',
                (array) ($data['blocked_countries'][$key] ?? [])
            )));
        }

        Settings::set('payment_methods', json_encode($enabled));
        Settings::set('payment_requires_billing', json_encode($requiresBilling));
        Settings::set('payment_blocked_countries', json_encode($blockedCountries));

        return redirect()
            ->to(route('admin.settings.edit').'#billing')
            ->with('status', 'Payment methods saved.');
    }

    public function updateCache(Request $request, StaticPageCache $cache): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'max_age' => ['required', 'integer', 'min:0', 'max:86400'],
        ]);

        $enabled = $request->boolean('enabled');

        Settings::set('static_cache_enabled', $enabled ? '1' : '0');
        Settings::set('static_cache_max_age', (string) $data['max_age']);

        if ($enabled) {
            $cache->ensureHeadersFile();
        } else {
            $cache->forgetAll();
        }

        return $this->cacheTabRedirect('Cache settings saved.');
    }

    public function updateLegal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'legal_terms_version' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'legal_effective_date' => ['nullable', 'string', 'max:60'],
            'legal_contact_email' => ['nullable', 'email', 'max:255'],
            'legal_jurisdiction' => ['nullable', 'string', 'max:255'],
            'legal_company_name' => ['nullable', 'string', 'max:255'],
            'legal_terms_content' => ['nullable', 'string', 'max:100000'],
            'legal_privacy_content' => ['nullable', 'string', 'max:100000'],
            'legal_cookies_content' => ['nullable', 'string', 'max:100000'],
            'retention_form_submissions_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'retention_closed_tickets_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'retention_activity_logs_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'retention_cron_runs_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'retention_failed_jobs_days' => ['required', 'integer', 'min:0', 'max:3650'],
        ], [
            'legal_terms_version.regex' => 'Use letters, numbers, dots, dashes and underscores only.',
        ]);

        Settings::set('legal_terms_version', ($data['legal_terms_version'] ?? null) ?: null);
        Settings::set('legal_effective_date', ($data['legal_effective_date'] ?? null) ?: null);
        Settings::set('legal_contact_email', ($data['legal_contact_email'] ?? null) ?: null);
        Settings::set('legal_jurisdiction', ($data['legal_jurisdiction'] ?? null) ?: null);
        Settings::set('legal_company_name', ($data['legal_company_name'] ?? null) ?: null);
        Settings::set('legal_terms_content', ($data['legal_terms_content'] ?? null) ?: null);
        Settings::set('legal_privacy_content', ($data['legal_privacy_content'] ?? null) ?: null);
        Settings::set('legal_cookies_content', ($data['legal_cookies_content'] ?? null) ?: null);
        Settings::set('retention_form_submissions_days', (string) $data['retention_form_submissions_days']);
        Settings::set('retention_closed_tickets_days', (string) $data['retention_closed_tickets_days']);
        Settings::set('retention_activity_logs_days', (string) $data['retention_activity_logs_days']);
        Settings::set('retention_cron_runs_days', (string) $data['retention_cron_runs_days']);
        Settings::set('retention_failed_jobs_days', (string) $data['retention_failed_jobs_days']);

        return redirect()
            ->to(route('admin.settings.edit').'#legal')
            ->with('status', 'Legal settings saved.');
    }

    public function updateSupport(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ticket_auto_close_enabled' => ['nullable', 'boolean'],
            'ticket_auto_close_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);

        Settings::set('ticket_auto_close_enabled', $request->boolean('ticket_auto_close_enabled') ? '1' : '0');
        Settings::set('ticket_auto_close_days', (string) $data['ticket_auto_close_days']);

        return redirect()
            ->to(route('admin.settings.edit').'#support')
            ->with('status', 'Support settings saved.');
    }

    public function regenerateCronToken(string $task): RedirectResponse
    {
        abort_unless(array_key_exists($task, (array) config('cron.tasks', [])), 404);

        CronTokens::regenerate($task);

        return redirect()
            ->to(route('admin.settings.edit').'#maintenance')
            ->with('status', 'Cron token regenerated. Update any external caller for this task.');
    }

    public function rebuildCacheSite(Site $site, StaticPageCache $cache, Renderer $renderer): RedirectResponse
    {
        $result = $cache->warm($site, $renderer);

        return $this->cacheTabRedirect($site->name.': rebuilt '.$result['files'].' files for '.$result['pages'].' pages.');
    }

    public function clearCacheSite(Site $site, StaticPageCache $cache): RedirectResponse
    {
        $cache->forgetSite($site);

        return $this->cacheTabRedirect('Cache cleared for '.$site->name.'.');
    }

    public function rebuildCacheAll(StaticPageCache $cache, Renderer $renderer): RedirectResponse
    {
        $files = 0;
        $pages = 0;

        foreach (Site::query()->orderBy('id')->get() as $site) {
            $result = $cache->warm($site, $renderer);
            $files += $result['files'];
            $pages += $result['pages'];
        }

        return $this->cacheTabRedirect('Rebuilt '.$files.' files for '.$pages.' pages.');
    }

    public function clearCacheAll(StaticPageCache $cache): RedirectResponse
    {
        $cache->forgetAll();

        return $this->cacheTabRedirect('Static page caches cleared.');
    }

    private function cacheTabRedirect(string $message): RedirectResponse
    {
        return redirect()
            ->to(route('admin.settings.edit').'#cache')
            ->with('status', $message);
    }

    public function update(Request $request, StaticPageCache $staticCache): RedirectResponse
    {
        $data = $request->validate([
            'sites_domain' => ['required', 'string', 'max:253'],
            'reserved_subdomains' => ['nullable', 'string', 'max:10000'],
        ]);

        $domain = Site::normalizeDomain($data['sites_domain']);

        if (! $domain || ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $domain)) {
            return back()->withInput()->withErrors([
                'sites_domain' => 'Enter a valid domain without protocol or path, for example example.com.',
            ]);
        }

        $previousHost = Site::appHost();
        $reserved = null;

        if ($request->has('reserved_subdomains')) {
            $reserved = collect(preg_split('/\R/', (string) $request->input('reserved_subdomains', '')))
                ->map(fn ($slug) => Str::lower(trim($slug)))
                ->filter()
                ->unique()
                ->sort()
                ->values();

            $invalid = $reserved->first(fn ($slug) => ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $slug));

            if ($invalid !== null) {
                return back()->withInput()->withErrors([
                    'reserved_subdomains' => 'Use one subdomain per line with lowercase letters, numbers and dashes only. Invalid entry: '.$invalid,
                ]);
            }
        }

        Settings::set('sites_domain', $domain);
        Settings::set('app_host', $domain);

        if ($reserved !== null) {
            Settings::set('reserved_subdomains', $reserved->toJson());
        }

        $staticCache->forgetAll();

        if ($previousHost !== $domain) {
            try {
                Artisan::call('route:clear');
            } catch (\Throwable $e) {
                Log::warning('Could not clear route cache after domain change', ['error' => $e->getMessage()]);
            }

            return redirect()
                ->to(Site::urlFor($domain).'/admin/settings')
                ->with('status', 'Sites domain and admin host updated to '.$domain.'. Sign in again if prompted.');
        }

        return back()->with('status', 'Sites domain updated. New website URLs now use '.$domain.'.');
    }
}
