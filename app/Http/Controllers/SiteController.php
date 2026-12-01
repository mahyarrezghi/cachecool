<?php

namespace App\Http\Controllers;

use App\Mail\AdminNewSite;
use App\Mail\SiteReady;
use App\Mail\VerifyContactEmail;
use App\Models\DomainClaim;
use App\Models\Site;
use App\Models\SitePage;
use App\Models\User;
use App\Services\Ai\TemplateSuggester;
use App\Services\Billing\PlanAccess;
use App\Services\Sites\DomainClaims;
use App\Services\Sites\DomainVerifier;
use App\Services\Sites\SiteAssets;
use App\Services\Sites\SiteBrief;
use App\Services\Sites\StaticPageCache;
use App\Services\Sites\UserStorage;
use App\Services\Support\MailNotifier;
use App\Services\Templates\TemplateRepository;
use App\Support\AiSettings;
use App\Support\CookieConsent;
use App\Support\CustomCode;
use App\Support\SiteSeo;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function __construct(
        private TemplateRepository $templates,
        private PlanAccess $access,
    ) {}

    public function index(): View
    {
        $sites = auth()->user()->sites()
            ->withCount([
                'pages',
                'submissions as unread_submissions_count' => fn ($query) => $query->whereNull('read_at'),
            ])
            ->withMax('submissions', 'created_at')
            ->latest()
            ->paginate(25);
        $brief = app(SiteBrief::class);

        return view('sites.index', [
            'sites' => $sites,
            'templates' => collect($this->templates->all()),
            'plan' => $this->access->effectivePlan(auth()->user()),
            'usage' => $this->access->usage(auth()->user()),
            'canCreate' => $this->access->canCreateSite(auth()->user()),
            'copyAssistantEnabled' => app(AiSettings::class)->isConfigured(),
            'briefComplete' => $sites->getCollection()
                ->mapWithKeys(fn (Site $site) => [$site->id => $brief->isComplete($site)])
                ->all(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->access->canCreateSite(auth()->user())) {
            return redirect()
                ->route('billing.index')
                ->with('status', 'Your plan is at its website limit. Upgrade to create another website.');
        }

        $templates = collect($this->templates->enabled());
        $requested = $request->query('category');
        $suggested = is_string($requested) && $templates->pluck('category')->contains($requested)
            ? $requested
            : null;

        return view('sites.create', [
            'templates' => $templates,
            'suggestedCategory' => $suggested,
            'suggestionEnabled' => app(TemplateSuggester::class)->enabled(),
        ]);
    }

    public function store(Request $request, MailNotifier $notifier): RedirectResponse
    {
        $input = $request->all();
        $input['slug'] = Str::slug((string) ($request->input('slug') ?: $request->input('name')));

        $reserved = Site::reservedSubdomains();

        $validated = validator($input, [
            'template' => ['required', 'string'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:160'],
            'slug' => [
                'required', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/',
                Rule::notIn($reserved),
                Rule::unique('sites', 'slug'),
            ],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ], [
            'slug.regex' => 'Use lowercase letters, numbers and dashes only.',
            'slug.not_in' => 'That subdomain is reserved.',
            'slug.unique' => 'That subdomain is already taken.',
        ])->validate();

        if (! $this->templates->isEnabled($validated['template'])) {
            return back()->withInput()->withErrors(['template' => 'That template is not available.']);
        }

        if (! $this->access->canCreateSite(auth()->user())) {
            return back()->withInput()->withErrors(['plan' => 'Your plan is at its website limit. Upgrade to create another website.']);
        }

        try {
            $site = DB::transaction(function () use ($validated) {
                $user = User::query()->lockForUpdate()->find(auth()->id());

                if (! $user || ! $this->access->canCreateSite($user)) {
                    throw ValidationException::withMessages([
                        'plan' => 'Your plan is at its website limit. Upgrade to create another website.',
                    ]);
                }

                $site = $user->sites()->create([
                    'name' => $validated['name'],
                    'description' => trim((string) ($validated['description'] ?? '')) ?: null,
                    'slug' => $validated['slug'],
                    'template_slug' => $validated['template'],
                    'contact_email' => $validated['contact_email'] ?? null,
                ]);

                foreach ($this->templates->pages($validated['template']) as $page) {
                    $site->pages()->create([
                        'path' => $page['path'],
                        'template_file' => $page['file'],
                        'title' => $page['name'] ?? $page['title'],
                    ]);
                }

                return $site;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return back()->withInput()->withErrors(['slug' => 'That subdomain is already taken.']);
            }

            throw $e;
        }

        if ($site->contact_email) {
            $this->sendContactEmailVerification($site);
        }

        $notifier->toAdmins(new AdminNewSite($site), $site->user);

        if (! $site->user->isAdmin()) {
            $notifier->to($site->user->email, new SiteReady($site));
        }

        if (app(AiSettings::class)->isConfigured()) {
            return redirect()
                ->route('sites.brief.edit', $site)
                ->with('status', 'Site created. Answer a few questions and we will write the copy for you.');
        }

        return redirect()
            ->route('sites.editor', $site)
            ->with('status', 'Site created. Start editing your pages.');
    }

    public function show(Site $site): View
    {
        $this->authorize('view', $site);
        $site->load('pages');

        return view('sites.show', [
            'site' => $site,
            'template' => $this->templates->find($site->template_slug),
            'submissionsCount' => $site->submissions()->where('is_spam', false)->count(),
            'unreadSubmissionsCount' => $site->submissions()->where('is_spam', false)->whereNull('read_at')->count(),
            'allowsCustomDomain' => auth()->user()->isAdmin() || $this->access->allowsCustomDomain($site->user),
            'cookieConsent' => CookieConsent::settings($site),
            'customCode' => CustomCode::settings($site),
            'siteSeo' => SiteSeo::settings($site),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $reserved = Site::reservedSubdomains();
        $domainTouched = $request->has('custom_domain');
        $domain = $domainTouched
            ? Site::normalizeDomain($request->input('custom_domain'))
            : $site->custom_domain;

        $slugRules = ['required', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/'];

        if ($request->input('slug') !== $site->slug) {
            $slugRules[] = Rule::notIn($reserved);
        }

        $slugRules[] = Rule::unique('sites', 'slug')->ignore($site->id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:160'],
            'slug' => $slugRules,
            'contact_email' => ['nullable', 'email', 'max:255'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,webp,gif', 'dimensions:max_width=8000,max_height=8000', 'max:1024'],
        ]);

        $contactEmailChanged = ($data['contact_email'] ?? null) !== $site->contact_email;
        $settings = $site->settings ?? [];

        if ($request->hasFile('favicon')) {
            $owner = $site->user ?? $request->user();

            $settings['favicon'] = app(UserStorage::class)->storeSiteFile(
                $owner,
                $site,
                $request->file('favicon'),
                'favicon',
                'favicon',
            );
        }

        if ($request->boolean('remove_favicon')) {
            unset($settings['favicon']);
        }

        if ($domainTouched && $request->filled('custom_domain') && $domain === null) {
            return back()->withInput()->withErrors(['custom_domain' => 'Enter a valid domain, for example example.com.']);
        }

        if ($domain && ($error = app(DomainVerifier::class)->invalidDomain($domain))) {
            return back()->withInput()->withErrors(['custom_domain' => $error]);
        }

        if ($domainTouched && $request->filled('custom_domain') && $domain !== $site->custom_domain
            && ! auth()->user()->isAdmin() && ! $this->access->allowsCustomDomain($site->user)) {
            return back()->withInput()->withErrors(['custom_domain' => 'Your plan does not include custom domains. Upgrade your plan to connect a domain.']);
        }

        $domainChanged = $domainTouched && $domain !== $site->custom_domain;

        $site->fill([
            'name' => $data['name'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'slug' => $data['slug'],
            'contact_email' => ($data['contact_email'] ?? null) ?: null,
            'settings' => $settings,
        ]);

        if ($domainTouched) {
            $site->custom_domain = $domain;
        }

        if ($domainChanged) {
            $site->domain_verified_at = null;
            $site->domain_status = $domain ? 'pending_dns' : 'none';
            $site->domain_verification_mode = null;
            $site->domain_error = null;
            $site->domain_checked_at = null;
            $site->domain_provisioned_at = null;
            $site->tls_provisioned_at = null;
            $site->cpanel_alias = null;
        }

        if ($contactEmailChanged) {
            $site->contact_email_verified_at = null;
        }

        $claims = app(DomainClaims::class);

        try {
            DB::transaction(function () use ($site, $domainTouched, $domain, $claims) {
                if ($domainTouched && $domain === null) {
                    $claims->release($site, $site->getOriginal('custom_domain'), keepPurchased: true);
                }

                if ($domainTouched && $domain !== null) {
                    if ($domain !== $site->getOriginal('custom_domain')) {
                        $claims->release($site, $site->getOriginal('custom_domain'), keepPurchased: true);
                    }

                    $claims->claim(
                        $site,
                        $domain,
                        DomainClaim::STATUS_PENDING,
                        now()->addDays(max(1, (int) config('sites.domain_claim_days', 7))),
                        'custom_domain',
                    );

                    if (Site::customDomainIsTaken($domain, $site->id)) {
                        throw ValidationException::withMessages([
                            'custom_domain' => 'That domain conflicts with a domain already used by another site.',
                        ]);
                    }
                }

                $site->save();
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return back()->withInput()->withErrors([
                    'custom_domain' => 'That domain conflicts with a domain already used by another site.',
                ]);
            }

            throw $e;
        }

        if ($contactEmailChanged && $site->contact_email) {
            $this->sendContactEmailVerification($site);
        }

        return back()->with('status', 'Settings saved.');
    }

    public function updateCookieConsent(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate([
            'cookie_consent_enabled' => ['nullable', 'boolean'],
            'cookie_consent_message' => ['nullable', 'string', 'max:500'],
            'cookie_consent_accept_label' => ['nullable', 'string', 'max:40'],
            'cookie_consent_policy_url' => ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if (trim((string) $value) !== '' && CookieConsent::safeUrl($value) === null) {
                    $fail('Enter a full http(s) URL or a path starting with /.');
                }
            }],
            'cookie_consent_policy_label' => ['nullable', 'string', 'max:60'],
        ]);

        $settings = $site->settings ?? [];
        $settings['cookie_consent'] = CookieConsent::fromInput([
            'enabled' => $request->boolean('cookie_consent_enabled'),
            'message' => $data['cookie_consent_message'] ?? '',
            'accept_label' => $data['cookie_consent_accept_label'] ?? '',
            'policy_url' => $data['cookie_consent_policy_url'] ?? '',
            'policy_label' => $data['cookie_consent_policy_label'] ?? '',
        ]);

        $site->settings = $settings;
        $site->save();

        return back()->with('status', 'Cookie consent settings saved.');
    }

    public function updateCustomCode(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate([
            'custom_code_head' => ['nullable', 'string', 'max:'.CustomCode::MAX_LENGTH],
            'custom_code_body' => ['nullable', 'string', 'max:'.CustomCode::MAX_LENGTH],
        ]);

        $settings = $site->settings ?? [];
        $customCode = CustomCode::fromInput([
            'head' => $data['custom_code_head'] ?? '',
            'body' => $data['custom_code_body'] ?? '',
        ]);

        if ($customCode['head'] === '' && $customCode['body'] === '') {
            unset($settings['custom_code']);
        } else {
            $settings['custom_code'] = $customCode;
        }

        $site->settings = $settings;
        $site->save();

        return back()->with('status', 'Custom code saved.');
    }

    public function updateSeo(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $request->validate([
            'seo_json_ld' => ['nullable', 'boolean'],
            'seo_llms_txt' => ['nullable', 'boolean'],
            'seo_sitemap' => ['nullable', 'boolean'],
            'seo_sitemap_index' => ['nullable', 'boolean'],
        ]);

        $settings = $site->settings ?? [];
        $settings['seo'] = SiteSeo::fromInput([
            'json_ld' => $request->boolean('seo_json_ld'),
            'llms_txt' => $request->boolean('seo_llms_txt'),
            'sitemap' => $request->boolean('seo_sitemap'),
            'sitemap_index' => $request->boolean('seo_sitemap_index'),
        ]);

        $site->settings = $settings;
        $site->save();

        return back()->with('status', 'Search and AI settings saved.');
    }

    public function resendContactEmailVerification(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $site->contact_email) {
            return back()->withErrors(['contact_email' => 'Add a contact email first.']);
        }

        $this->sendContactEmailVerification($site);

        return back()->with('status', 'Verification email sent to '.$site->contact_email.'.');
    }

    private function sendContactEmailVerification(Site $site): void
    {
        if (! $site->contact_email) {
            return;
        }

        $url = URL::temporarySignedRoute('sites.contact-email.verify', now()->addDays(7), [
            'site' => $site->uuid,
            'email' => hash('sha256', strtolower(trim($site->contact_email))),
        ]);

        try {
            Mail::to($site->contact_email)->queue((new VerifyContactEmail($site, $url))->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not send contact email verification', [
                'site' => $site->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function editTemplate(Site $site): View
    {
        $this->authorize('update', $site);

        return view('sites.template', [
            'site' => $site,
            'current' => $this->templates->find($site->template_slug),
            'templates' => collect($this->templates->enabled())->except($site->template_slug),
        ]);
    }

    public function updateTemplate(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate([
            'template' => ['required', 'string'],
            '_cc_reset' => ['required', 'accepted'],
        ], [
            '_cc_reset.required' => 'Confirm that existing pages and content will be deleted.',
            '_cc_reset.accepted' => 'Confirm that existing pages and content will be deleted.',
        ]);

        if ($data['template'] === $site->template_slug) {
            return back()->withErrors(['template' => 'This website already uses that template.']);
        }

        if (! $this->templates->isEnabled($data['template'])) {
            return back()->withErrors(['template' => 'That template is not available.']);
        }

        DB::transaction(function () use ($site, $data) {
            SitePage::query()->where('site_id', $site->id)->delete();

            $settings = $site->settings ?? [];
            unset($settings['colors']);

            $site->template_slug = $data['template'];
            $site->settings = $settings;
            $site->save();

            foreach ($this->templates->pages($data['template']) as $page) {
                $site->pages()->create([
                    'path' => $page['path'],
                    'template_file' => $page['file'],
                    'title' => $page['name'] ?? $page['title'],
                ]);
            }
        });

        return redirect()
            ->route('sites.show', $site)
            ->with('status', 'Template changed. Your pages and content were reset.');
    }

    public function publish(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate([
            '_cc_visibility' => ['required', 'accepted'],
            'published_pages' => ['array'],
            'published_pages.*' => ['integer'],
        ]);

        $published = array_map('intval', $data['published_pages'] ?? []);

        foreach ($site->pages as $page) {
            // The home page is the entry point and cannot be deleted either.
            $page->updateQuietly([
                'is_published' => $page->path === '/' || in_array($page->id, $published, true),
            ]);
        }

        $site->touchQuietly();

        app(StaticPageCache::class)->forgetForSiteId($site->id);

        return back()->with('status', 'Page visibility updated.');
    }

    public function duplicate(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $this->access->canCreateSite(auth()->user())) {
            return back()->withErrors(['plan' => 'Your plan is at its website limit. Upgrade to create another website.']);
        }

        try {
            $copy = DB::transaction(function () use ($site) {
                $user = User::query()->lockForUpdate()->find(auth()->id());

                if (! $user || ! $this->access->canCreateSite($user)) {
                    throw ValidationException::withMessages([
                        'plan' => 'Your plan is at its website limit. Upgrade to create another website.',
                    ]);
                }

                $base = $site->slug.'-copy';
                $slug = $base;
                $suffix = 2;

                while (Site::query()->where('slug', $slug)->exists()) {
                    $slug = $base.'-'.$suffix++;
                }

                $copy = $user->sites()->create([
                    'name' => Str::limit($site->name.' copy', 100, ''),
                    'slug' => $slug,
                    'template_slug' => $site->template_slug,
                    'contact_email' => $site->contact_email,
                    'settings' => $site->settings,
                ]);

                $copy->settings = app(SiteAssets::class)->copySettingsAssets($site, $copy, $copy->settings ?? []);
                $copy->save();

                foreach ($site->pages as $page) {
                    $copy->pages()->create([
                        'path' => $page->path,
                        'template_file' => $page->template_file,
                        'title' => $page->title,
                        'content' => $page->content,
                        'seo' => $page->seo,
                        'is_published' => $page->is_published,
                    ]);
                }

                return $copy;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return back()->withErrors(['slug' => 'That website name was taken while duplicating. Try again.']);
            }

            throw $e;
        }

        return redirect()
            ->route('sites.editor', $copy)
            ->with('status', 'Website duplicated.');
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true);
    }

    public function updatePage(Request $request, Site $site, SitePage $page): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($page->site_id === $site->id, 404);

        $isHome = $page->path === '/';

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'path' => $isHome ? ['nullable'] : [
                'required', 'string', 'max:100',
                'regex:#^/[a-z0-9][a-z0-9/-]*$#i',
                'not_regex:#(?i)^/index/?$|/$#',
                Rule::unique('site_pages', 'path')->where('site_id', $site->id)->ignore($page->id),
            ],
        ], [
            'path.regex' => 'Use a path such as /about or /services/web-design.',
            'path.not_regex' => 'Do not end paths with a slash or use /index.',
            'path.unique' => 'Another page already uses that path.',
        ]);

        $page->update([
            'title' => $data['title'],
            'path' => $isHome ? '/' : $data['path'],
        ]);

        return back()->with('status', 'Page updated.');
    }

    public function duplicatePage(Site $site, SitePage $page): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($page->site_id === $site->id, 404);

        $base = $page->path === '/' ? '/home' : $page->path;
        $path = $base.'-copy';
        $suffix = 2;

        while ($site->pages()->where('path', $path)->exists()) {
            $path = $base.'-copy-'.$suffix++;
        }

        $copy = $site->pages()->create([
            'path' => $path,
            'template_file' => $page->template_file,
            'title' => Str::limit($page->title.' copy', 100, ''),
            'content' => $page->content,
            'seo' => $page->seo,
            'is_published' => false,
        ]);

        return back()->with('status', 'Page duplicated. Edit it from the page list.');
    }

    public function destroyPage(Site $site, SitePage $page): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($page->site_id === $site->id, 404);

        if ($page->path === '/' || $site->pages()->count() <= 1) {
            return back()->withErrors(['page' => 'The home page cannot be deleted.']);
        }

        $page->delete();

        return back()->with('status', 'Page deleted.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('delete', $site);

        $site->delete();

        return redirect()->route('sites.index')->with('status', 'Site deleted.');
    }
}
