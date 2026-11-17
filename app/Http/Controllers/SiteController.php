<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Services\Sites\SiteAssets;
use App\Services\Templates\TemplateRepository;
use App\Support\PublicSuffixList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $sites = auth()->user()->sites()->withCount('pages')->latest()->paginate(25);

        return view('sites.index', [
            'sites' => $sites,
            'templates' => collect($this->templates->all()),
            'plan' => $this->access->effectivePlan(auth()->user()),
            'usage' => $this->access->usage(auth()->user()),
            'canCreate' => $this->access->canCreateSite(auth()->user()),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->access->canCreateSite(auth()->user())) {
            return redirect()
                ->route('billing.index')
                ->with('status', 'Your plan is at its website limit. Upgrade to create another website.');
        }

        return view('sites.create', ['templates' => collect($this->templates->enabled())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->all();
        $input['slug'] = Str::slug((string) ($request->input('slug') ?: $request->input('name')));

        $reserved = Site::reservedSubdomains();

        $validated = validator($input, [
            'template' => ['required', 'string'],
            'name' => ['required', 'string', 'max:100'],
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

        $site = DB::transaction(function () use ($validated) {
            $user = User::query()->lockForUpdate()->find(auth()->id());

            if (! $user || ! $this->access->canCreateSite($user)) {
                throw ValidationException::withMessages([
                    'plan' => 'Your plan is at its website limit. Upgrade to create another website.',
                ]);
            }

            $site = $user->sites()->create([
                'name' => $validated['name'],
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
            'submissionsCount' => $site->submissions()->count(),
            'allowsCustomDomain' => auth()->user()->isAdmin() || $this->access->allowsCustomDomain($site->user),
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
            'slug' => $slugRules,
            'contact_email' => ['nullable', 'email', 'max:255'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,webp,gif', 'max:1024'],
        ]);

        $settings = $site->settings ?? [];

        if ($request->hasFile('favicon')) {
            $settings['favicon'] = app(SiteAssets::class)->store($site, $request->file('favicon'), 'favicon');
        }

        if ($request->boolean('remove_favicon')) {
            unset($settings['favicon']);
        }

        if ($domainTouched && $request->filled('custom_domain') && $domain === null) {
            return back()->withInput()->withErrors(['custom_domain' => 'Enter a valid domain, for example example.com.']);
        }

        if ($domain && ($domain === Site::baseDomain() || str_ends_with($domain, '.'.Site::baseDomain()))) {
            return back()->withInput()->withErrors(['custom_domain' => 'That domain belongs to this platform.']);
        }

        if ($domain && PublicSuffixList::isSuffix($domain)) {
            return back()->withInput()->withErrors(['custom_domain' => 'Enter a registrable domain, for example example.com.']);
        }

        if ($domainTouched && $request->filled('custom_domain') && $domain !== $site->custom_domain
            && ! auth()->user()->isAdmin() && ! $this->access->allowsCustomDomain($site->user)) {
            return back()->withInput()->withErrors(['custom_domain' => 'Your plan does not include custom domains. Upgrade your plan to connect a domain.']);
        }

        if ($domain && $this->customDomainConflicts($domain, $site->id)) {
            return back()->withInput()->withErrors(['custom_domain' => 'That domain conflicts with a domain already used by another site.']);
        }

        $domainChanged = $domainTouched && $domain !== $site->custom_domain;

        $site->fill([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'contact_email' => ($data['contact_email'] ?? null) ?: null,
            'settings' => $settings,
        ]);

        if ($domainTouched) {
            $site->custom_domain = $domain;
        }

        if ($domainChanged) {
            $site->domain_verified_at = null;
        }

        $site->save();

        return back()->with('status', 'Settings saved.');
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
            $page->update(['is_published' => in_array($page->id, $published, true)]);
        }

        $site->touch();

        return back()->with('status', 'Page visibility updated.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('delete', $site);

        $site->delete();

        return redirect()->route('sites.index')->with('status', 'Site deleted.');
    }

    private function customDomainConflicts(string $domain, int $siteId): bool
    {
        $candidates = [$domain];
        $parts = explode('.', $domain);

        while (count($parts) > 2) {
            array_shift($parts);
            $candidates[] = implode('.', $parts);
        }

        return Site::whereKeyNot($siteId)->whereIn('custom_domain', $candidates)->exists();
    }
}
