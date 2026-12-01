<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CronRun;
use App\Models\Site;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\Payments\PaymentGateways;
use App\Services\Sites\ImageOptimizer;
use App\Services\Sites\MainSite;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use App\Support\AiSettings;
use App\Support\Branding;
use App\Support\CronTokens;
use App\Support\Format;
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
                'token' => CronTokens::tokenFor($key),
                'header_url' => route('cron.run.header'),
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
            'billingRenewalLeadDays' => (int) (Settings::get('billing_renewal_lead_days') ?? config('billing.renewal_lead_days', 14)),
            'billingCurrency' => Format::currency(),
            'defaultStorageMb' => (int) (Settings::get('default_storage_mb') ?? config('sites.default_storage_mb', 250)),
            'defaultTicketStorageMb' => (int) (Settings::get('default_ticket_storage_mb') ?? config('sites.default_ticket_storage_mb', 50)),
            'defaultMaxOpenTickets' => (int) (Settings::get('default_max_open_tickets') ?? config('sites.default_max_open_tickets', 5)),
            'maxUploadKb' => (int) (Settings::get('max_upload_kb') ?? config('sites.max_upload_kb', 5120)),
            'imageOptimize' => filter_var(Settings::get('image_optimize', config('sites.image_optimize', true)), FILTER_VALIDATE_BOOLEAN),
            'imageMaxDimension' => (int) (Settings::get('image_max_dimension') ?? config('sites.image_max_dimension', 2400)),
            'imageQuality' => (int) (Settings::get('image_quality') ?? config('sites.image_quality', 82)),
            'imageOptimizeMinKb' => (int) (Settings::get('image_optimize_min_kb') ?? ((int) config('sites.image_optimize_min_bytes', 300 * 1024) / 1024)),
            'uploadPruneGraceHours' => (int) (Settings::get('upload_prune_grace_hours') ?? config('sites.upload_prune_grace_hours', 24)),
            'domainsListUrl' => (string) (Settings::get('domains_list_url') ?: config('domains.list_url')),
            'domainsMarkup' => (float) (Settings::get('domains_markup') ?? config('domains.markup', 1.30)),
            'domainsTimeout' => (int) (Settings::get('domains_timeout') ?? config('domains.timeout', 10)),
            'domainsSearchTtl' => (int) (Settings::get('domains_search_ttl') ?? config('domains.search_ttl', 60)),
            'domainsUserAgent' => (string) (Settings::get('domains_user_agent') ?: config('domains.user_agent', '')),
            'siteServerIp' => implode(', ', Site::serverIps()),
            'domainNameservers' => Site::nameservers(),
            'tlsProbeHost' => (string) (Settings::get('tls_probe_host') ?: config('sites.tls_probe_host', '')),
            'tlsProbePort' => (int) (Settings::get('tls_probe_port') ?? config('sites.tls_probe_port', 443)),
            'billingInstructions' => (string) (Settings::get('billing_instructions') ?? ''),
            'billingCompany' => (string) (Settings::get('billing_company') ?? ''),
            'billingTaxPercent' => (float) (Settings::get('billing_tax_percent') ?? 0),
            'card2cryptoWallet' => (string) (Settings::get('card2crypto_wallet') ?? config('payments.card2crypto.wallet', '')),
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
            'ai' => app(AiSettings::class),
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
            $optimized = filter_var(Settings::get('image_optimize', config('sites.image_optimize', true)), FILTER_VALIDATE_BOOLEAN)
                ? app(ImageOptimizer::class)->optimize($file->getRealPath(), true, 'webp')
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
            'billing_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'billing_grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing_reminder_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing_renewal_lead_days' => ['required', 'integer', 'min:0', 'max:60'],
            'billing_tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'billing_instructions' => ['nullable', 'string', 'max:5000'],
            'billing_company' => ['nullable', 'string', 'max:255'],
            'card2crypto_wallet' => ['nullable', 'string', 'max:255', 'regex:/^0x[a-fA-F0-9]{40}$/'],
        ]);

        if (! empty($data['billing_currency'])) {
            Settings::set('billing_currency', strtoupper($data['billing_currency']));
        }

        Settings::set('billing_grace_days', (string) $data['billing_grace_days']);
        Settings::set('billing_reminder_days', (string) $data['billing_reminder_days']);
        Settings::set('billing_renewal_lead_days', (string) $data['billing_renewal_lead_days']);
        Settings::set('billing_tax_percent', (string) round((float) ($data['billing_tax_percent'] ?? 0), 2));
        Settings::set('billing_instructions', ($data['billing_instructions'] ?? null) ?: null);
        Settings::set('billing_company', ($data['billing_company'] ?? null) ?: null);
        Settings::set('card2crypto_wallet', ($data['card2crypto_wallet'] ?? null) ?: null);

        app(StaticPageCache::class)->forgetAll();

        return redirect()
            ->to(route('admin.settings.edit').'#billing')
            ->with('status', 'Billing settings saved.');
    }

    public function updatePlatform(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_storage_mb' => ['required', 'integer', 'min:1', 'max:1000000'],
            'default_ticket_storage_mb' => ['required', 'integer', 'min:1', 'max:1000000'],
            'default_max_open_tickets' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_upload_kb' => ['required', 'integer', 'min:1', 'max:1048576'],
            'image_optimize' => ['nullable', 'boolean'],
            'image_max_dimension' => ['required', 'integer', 'min:64', 'max:20000'],
            'image_quality' => ['required', 'integer', 'min:1', 'max:100'],
            'image_optimize_min_kb' => ['required', 'integer', 'min:0', 'max:1048576'],
            'upload_prune_grace_hours' => ['required', 'integer', 'min:0', 'max:8760'],
        ]);

        Settings::set('default_storage_mb', (string) $data['default_storage_mb']);
        Settings::set('default_ticket_storage_mb', (string) $data['default_ticket_storage_mb']);
        Settings::set('default_max_open_tickets', (string) $data['default_max_open_tickets']);
        Settings::set('max_upload_kb', (string) $data['max_upload_kb']);
        Settings::set('image_optimize', $request->boolean('image_optimize') ? '1' : '0');
        Settings::set('image_max_dimension', (string) $data['image_max_dimension']);
        Settings::set('image_quality', (string) $data['image_quality']);
        Settings::set('image_optimize_min_kb', (string) $data['image_optimize_min_kb']);
        Settings::set('upload_prune_grace_hours', (string) $data['upload_prune_grace_hours']);

        return redirect()
            ->to(route('admin.settings.edit').'#platform')
            ->with('status', 'Platform settings saved.');
    }

    public function updateDomains(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domains_list_url' => ['required', 'url', 'max:500'],
            'domains_markup' => ['required', 'numeric', 'min:1', 'max:100'],
            'domains_timeout' => ['required', 'integer', 'min:1', 'max:120'],
            'domains_search_ttl' => ['required', 'integer', 'min:0', 'max:86400'],
            'domains_user_agent' => ['nullable', 'string', 'max:255'],
            'site_server_ip' => ['nullable', 'string', 'max:2000'],
            'domain_nameservers' => ['nullable', 'string', 'max:5000'],
            'tls_probe_host' => ['nullable', 'string', 'max:255'],
            'tls_probe_port' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);

        $serverIps = collect(preg_split('/[\s,]+/', (string) ($data['site_server_ip'] ?? '')))
            ->filter()
            ->unique()
            ->values();

        $invalidIp = $serverIps->first(fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) === false);

        if ($invalidIp !== null) {
            return back()->withInput()->withErrors([
                'site_server_ip' => 'Enter valid IPv4 or IPv6 addresses, separated by commas. Invalid entry: '.$invalidIp,
            ]);
        }

        $nameservers = collect(preg_split('/[\s,]+/', (string) ($data['domain_nameservers'] ?? '')))
            ->map(fn ($nameserver) => strtolower(rtrim(trim($nameserver), '.')))
            ->filter()
            ->unique()
            ->values();

        $invalidNameserver = $nameservers->first(fn ($nameserver) => ! preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $nameserver) || ! str_contains($nameserver, '.'));

        if ($invalidNameserver !== null) {
            return back()->withInput()->withErrors([
                'domain_nameservers' => 'Use one nameserver hostname per line. Invalid entry: '.$invalidNameserver,
            ]);
        }

        Settings::set('domains_list_url', $data['domains_list_url']);
        Settings::set('domains_markup', (string) round((float) $data['domains_markup'], 2));
        Settings::set('domains_timeout', (string) $data['domains_timeout']);
        Settings::set('domains_search_ttl', (string) $data['domains_search_ttl']);
        Settings::set('domains_user_agent', ($data['domains_user_agent'] ?? null) ?: null);
        Settings::set('site_server_ip', $serverIps->isEmpty() ? null : $serverIps->implode(','));
        Settings::set('domain_nameservers', $nameservers->isEmpty() ? null : $nameservers->toJson());
        Settings::set('tls_probe_host', ($data['tls_probe_host'] ?? null) ?: null);
        Settings::set('tls_probe_port', (string) $data['tls_probe_port']);

        return redirect()
            ->to(route('admin.settings.edit').'#domains')
            ->with('status', 'Domain settings saved.');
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

    public function updateAi(Request $request, AiSettings $ai): RedirectResponse
    {
        $data = $request->validate([
            'ai_enabled' => ['nullable', 'boolean'],
            'ai_base_url' => ['nullable', 'url', 'max:500'],
            'ai_model' => ['nullable', 'string', 'max:120'],
            'ai_spam_enabled' => ['nullable', 'boolean'],
            'ai_spam_model' => ['nullable', 'string', 'max:120'],
            'ai_api_key' => ['nullable', 'string', 'max:500'],
            'ai_remove_key' => ['nullable', 'boolean'],
            'ai_timeout' => ['nullable', 'integer', 'min:5', 'max:300'],
            'ai_test' => ['nullable', 'boolean'],
        ]);

        $base = rtrim(trim((string) ($data['ai_base_url'] ?? '')), '/');

        if (($request->boolean('ai_enabled') || $request->boolean('ai_spam_enabled')) && $base === '') {
            return back()->withInput()->withErrors([
                'ai_base_url' => 'Enter the provider base URL before enabling the AI features.',
            ]);
        }

        if ($request->boolean('ai_enabled') && trim((string) ($data['ai_model'] ?? '')) === '') {
            return back()->withInput()->withErrors([
                'ai_model' => 'Enter the model before enabling the copy assistant.',
            ]);
        }

        Settings::set(AiSettings::ENABLED, $request->boolean('ai_enabled') ? '1' : '0');
        Settings::set(AiSettings::BASE_URL, $base !== '' ? $base : null);
        Settings::set(AiSettings::MODEL, trim((string) ($data['ai_model'] ?? '')) ?: null);
        Settings::set(AiSettings::SPAM_ENABLED, $request->boolean('ai_spam_enabled') ? '1' : '0');
        Settings::set(AiSettings::SPAM_MODEL, trim((string) ($data['ai_spam_model'] ?? '')) ?: null);
        Settings::set(AiSettings::TIMEOUT, (string) ($data['ai_timeout'] ?? 60));

        if ($request->boolean('ai_remove_key')) {
            $ai->storeApiKey(null);
        } elseif (trim((string) ($data['ai_api_key'] ?? '')) !== '') {
            $ai->storeApiKey((string) $data['ai_api_key']);
        }

        if (! $request->boolean('ai_test')) {
            return redirect()
                ->to(route('admin.settings.edit').'#ai')
                ->with('status', 'AI settings saved.');
        }

        try {
            $result = app(AiClient::class)->test();
        } catch (AiException $e) {
            return redirect()
                ->to(route('admin.settings.edit').'#ai')
                ->withErrors(['ai_base_url' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->to(route('admin.settings.edit').'#ai')
            ->with('status', 'AI settings saved. '.$result['model'].' replied in '.$result['ms'].' ms.');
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
