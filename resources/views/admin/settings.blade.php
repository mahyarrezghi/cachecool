<x-app-layout>
    <x-slot name="title">Platform settings</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Platform settings</h2>
                <p class="mt-1 text-sm text-gray-500">Domains and static cache for customer websites.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    @php
        $cacheTab = $errors->has('max_age') || $errors->has('enabled');
        $billingTab = $errors->has('billing_currency') || $errors->has('billing_grace_days') || $errors->has('billing_reminder_days') || $errors->has('billing_instructions') || $errors->has('billing_company') || $errors->has('methods');
        $brandingTab = $errors->has('app_name') || $errors->has('logo');
        $mainSiteTab = $errors->has('template') || $errors->has('_cc_reset');
        $supportTab = $errors->has('ticket_auto_close_days');
        $platformTab = $errors->has('default_storage_mb') || $errors->has('default_ticket_storage_mb') || $errors->has('default_max_open_tickets') || $errors->has('max_upload_kb') || $errors->has('image_max_dimension') || $errors->has('image_quality') || $errors->has('image_optimize_min_kb') || $errors->has('upload_prune_grace_hours');
        $domainsTab = $errors->has('domains_list_url') || $errors->has('domains_markup') || $errors->has('domains_timeout') || $errors->has('domains_search_ttl') || $errors->has('domains_user_agent') || $errors->has('site_server_ip') || $errors->has('domain_nameservers') || $errors->has('tls_probe_host') || $errors->has('tls_probe_port');
        $legalTab = $errors->has('legal_terms_version') || $errors->has('legal_effective_date') || $errors->has('legal_contact_email') || $errors->has('legal_jurisdiction') || $errors->has('legal_company_name') || $errors->has('legal_terms_content') || $errors->has('legal_privacy_content') || $errors->has('legal_cookies_content') || $errors->has('retention_form_submissions_days') || $errors->has('retention_closed_tickets_days') || $errors->has('retention_activity_logs_days') || $errors->has('retention_cron_runs_days') || $errors->has('retention_failed_jobs_days');
        $aiTab = $errors->has('ai_base_url') || $errors->has('ai_model') || $errors->has('ai_api_key') || $errors->has('ai_timeout') || $errors->has('ai_spam_model');
        $errorSection = match (true) {
            $brandingTab => 'branding',
            $billingTab => 'billing',
            $mainSiteTab => 'main-site',
            $cacheTab => 'cache',
            $supportTab => 'support',
            $aiTab => 'ai',
            $legalTab => 'legal',
            $platformTab => 'platform',
            $domainsTab => 'domains',
            default => 'domain',
        };
    @endphp

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8"
             x-data="{ section: '{{ $errorSection }}', init() { const hash = window.location.hash.slice(1); if (['domain', 'branding', 'main-site', 'billing', 'cache', 'support', 'ai', 'legal', 'platform', 'domains', 'maintenance'].includes(hash)) { this.section = hash; } } }">
            <x-auth-session-status :status="session('status')" />

            <div class="grid gap-6 lg:grid-cols-4">
                <aside class="lg:col-span-1">
                    <div class="rounded-lg border border-gray-200 bg-white p-2 shadow-xs lg:sticky lg:top-6">
                        <p class="px-3 pb-1 pt-2 text-xs font-medium uppercase tracking-wide text-gray-500">Settings</p>
                        <nav class="space-y-1" role="tablist" aria-label="Settings sections" aria-orientation="vertical">
                            <button type="button"
                                    role="tab" aria-controls="settings-domain" :aria-selected="section === 'domain'" :tabindex="section === 'domain' ? 0 : -1"
                                    @click="section = 'domain'; history.replaceState(null, '', location.pathname)"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'domain' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Sites domain</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-branding" :aria-selected="section === 'branding'" :tabindex="section === 'branding' ? 0 : -1"
                                    @click="section = 'branding'; history.replaceState(null, '', '#branding')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'branding' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Branding</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-main-site" :aria-selected="section === 'main-site'" :tabindex="section === 'main-site' ? 0 : -1"
                                    @click="section = 'main-site'; history.replaceState(null, '', '#main-site')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'main-site' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Main site</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-billing" :aria-selected="section === 'billing'" :tabindex="section === 'billing' ? 0 : -1"
                                    @click="section = 'billing'; history.replaceState(null, '', '#billing')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'billing' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Billing</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-platform" :aria-selected="section === 'platform'" :tabindex="section === 'platform' ? 0 : -1"
                                    @click="section = 'platform'; history.replaceState(null, '', '#platform')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'platform' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Platform</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-domains" :aria-selected="section === 'domains'" :tabindex="section === 'domains' ? 0 : -1"
                                    @click="section = 'domains'; history.replaceState(null, '', '#domains')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'domains' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Domains</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-cache" :aria-selected="section === 'cache'" :tabindex="section === 'cache' ? 0 : -1"
                                    @click="section = 'cache'; history.replaceState(null, '', '#cache')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'cache' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Static cache</span>
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ number_format($cacheTotals['files']) }}</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-support" :aria-selected="section === 'support'" :tabindex="section === 'support' ? 0 : -1"
                                    @click="section = 'support'; history.replaceState(null, '', '#support')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'support' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Support</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-ai" :aria-selected="section === 'ai'" :tabindex="section === 'ai' ? 0 : -1"
                                    @click="section = 'ai'; history.replaceState(null, '', '#ai')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'ai' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>AI copy</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-legal" :aria-selected="section === 'legal'" :tabindex="section === 'legal' ? 0 : -1"
                                    @click="section = 'legal'; history.replaceState(null, '', '#legal')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'legal' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Legal</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-maintenance" :aria-selected="section === 'maintenance'" :tabindex="section === 'maintenance' ? 0 : -1"
                                    @click="section = 'maintenance'; history.replaceState(null, '', '#maintenance')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'maintenance' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Maintenance</span>
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ $cronTasks->count() }}</span>
                            </button>
                        </nav>
                    </div>
                </aside>

                <div class="lg:col-span-3">
                    <section id="settings-domain" role="tabpanel" x-show="section === 'domain'" x-cloak>
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">Sites domain</h3>
                                <p class="mt-1 text-sm text-gray-500">
                                    Every website gets a subdomain on this domain, and the admin app moves to it too.
                                    Currently serving the app on
                                    <code class="rounded bg-gray-100 px-1">{{ \App\Models\Site::appHost() }}</code>.
                                    Make sure DNS and a TLS certificate for the new domain point to this app before saving;
                                    changing it signs you out and route caches are cleared automatically.
                                </p>
                            </div>

                            <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5 px-5 py-5">
                                @csrf
                                @method('PATCH')

                                <div>
                                    <x-input-label for="sites_domain" value="Sites domain" />
                                    <x-text-input id="sites_domain" name="sites_domain" type="text" class="mt-1 block w-full"
                                                  :value="old('sites_domain', $sitesDomain)" placeholder="dev.cache.cool" required />
                                    <x-input-error :messages="$errors->get('sites_domain')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="reserved_subdomains" value="Reserved subdomains" />
                                    <textarea id="reserved_subdomains" name="reserved_subdomains" rows="8"
                                              class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('reserved_subdomains', implode("\n", $reservedSubdomains)) }}</textarea>
                                    <p class="mt-1 text-xs text-gray-500">
                                        One per line. Customers cannot register these subdomains. This list replaces the
                                        built-in defaults, so keep entries like <code class="rounded bg-gray-100 px-1">www</code>,
                                        <code class="rounded bg-gray-100 px-1">admin</code> and
                                        <code class="rounded bg-gray-100 px-1">api</code> if you still want them blocked.
                                    </p>
                                    <x-input-error :messages="$errors->get('reserved_subdomains')" class="mt-2" />
                                </div>

                                <div class="pt-1">
                                    <x-primary-button>Save settings</x-primary-button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <section id="settings-branding" role="tabpanel" x-show="section === 'branding'" x-cloak>
                        @include('admin.settings-branding')
                    </section>

                    <section id="settings-main-site" role="tabpanel" x-show="section === 'main-site'" x-cloak>
                        @include('admin.settings-main-site')
                    </section>

                    <section id="settings-billing" role="tabpanel" x-show="section === 'billing'" x-cloak>
                        @include('admin.settings-billing')
                    </section>

                    <section id="settings-platform" role="tabpanel" x-show="section === 'platform'" x-cloak>
                        @include('admin.settings-platform')
                    </section>

                    <section id="settings-domains" role="tabpanel" x-show="section === 'domains'" x-cloak>
                        @include('admin.settings-domains')
                    </section>

                    <section id="settings-cache" role="tabpanel" x-show="section === 'cache'" x-cloak>
                        @include('admin.settings-cache')
                    </section>

                    <section id="settings-support" role="tabpanel" x-show="section === 'support'" x-cloak>
                        @include('admin.settings-support')
                    </section>

                    <section id="settings-legal" role="tabpanel" x-show="section === 'legal'" x-cloak>
                        @include('admin.settings-legal')
                    </section>

                    <section id="settings-ai" role="tabpanel" x-show="section === 'ai'" x-cloak>
                        @include('admin.settings-ai')
                    </section>

                    <section id="settings-maintenance" role="tabpanel" x-show="section === 'maintenance'" x-cloak>
                        @include('admin.settings-maintenance')
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
