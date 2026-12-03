<x-app-layout>
    <x-slot name="title">{{ $site->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('sites.index') }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; Websites</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">{{ $site->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">Settings, domain and page visibility.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('sites.editor', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit content</a>
                <form method="POST" action="{{ route('sites.duplicate', $site) }}">
                    @csrf
                    <x-secondary-button type="submit">Duplicate</x-secondary-button>
                </form>
            </div>
        </div>
    </x-slot>

    @php
        $errorSection = match (true) {
            $errors->has('file') || $errors->has('target') => 'branding',
            $errors->has('custom_domain') => 'domain',
            $errors->has('page') || $errors->has('title') || $errors->has('path') || $errors->has('published_pages') || $errors->has('_cc_visibility') => 'pages',
            $errors->has('seo_json_ld') || $errors->has('seo_llms_txt') || $errors->has('seo_sitemap') || $errors->has('seo_sitemap_index') => 'seo',
            $errors->has('cookie_consent_message') || $errors->has('cookie_consent_accept_label') || $errors->has('cookie_consent_policy_url') || $errors->has('cookie_consent_policy_label') => 'privacy',
            $errors->has('custom_code_head') || $errors->has('custom_code_body') => 'privacy',
            default => '',
        };
    @endphp

    <div class="py-10">
        <noscript>
            <style>
                [role="tabpanel"] {
                    display: block !important;
                }
            </style>
        </noscript>

        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8"
             x-data="{
                 section: '',
                 tabs: ['general', 'branding', 'domain', 'pages', 'seo', 'privacy', 'danger'],
                 init() {
                     const stored = localStorage.getItem('site-settings-{{ $site->uuid }}');
                     const hash = window.location.hash.slice(1);
                     const errorSection = '{{ $errorSection }}';
                     this.section = this.tabs.includes(errorSection) ? errorSection
                         : (this.tabs.includes(hash) ? hash : (this.tabs.includes(stored) ? stored : 'general'));
                 },
                 select(name) {
                     this.section = name;
                     localStorage.setItem('site-settings-{{ $site->uuid }}', name);
                     window.history.replaceState(null, '', '#' + name);
                 }
             }">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->has('plan') || $errors->has('page'))
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first('plan') ?: $errors->first('page') }}
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-4">
                <aside class="lg:col-span-1">
                    <div class="rounded-lg border border-gray-200 bg-white p-2 shadow-xs lg:sticky lg:top-6">
                        <p class="px-3 pb-1 pt-2 text-xs font-medium uppercase tracking-wide text-gray-500">Website settings</p>
                        <nav class="space-y-1" role="tablist" aria-label="Website settings sections" aria-orientation="vertical">
                            <button type="button"
                                    role="tab" aria-controls="settings-general" :aria-selected="section === 'general'" :tabindex="section === 'general' ? 0 : -1"
                                    @click="select('general')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'general' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>General</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-branding" :aria-selected="section === 'branding'" :tabindex="section === 'branding' ? 0 : -1"
                                    @click="select('branding')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'branding' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Branding</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-domain" :aria-selected="section === 'domain'" :tabindex="section === 'domain' ? 0 : -1"
                                    @click="select('domain')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'domain' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Domain</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-pages" :aria-selected="section === 'pages'" :tabindex="section === 'pages' ? 0 : -1"
                                    @click="select('pages')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'pages' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Pages &amp; template</span>
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ $site->pages->count() }}</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-seo" :aria-selected="section === 'seo'" :tabindex="section === 'seo' ? 0 : -1"
                                    @click="select('seo')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'seo' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Search &amp; AI</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-privacy" :aria-selected="section === 'privacy'" :tabindex="section === 'privacy' ? 0 : -1"
                                    @click="select('privacy')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'privacy' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100'">
                                <span>Privacy &amp; code</span>
                            </button>
                            <button type="button"
                                    role="tab" aria-controls="settings-danger" :aria-selected="section === 'danger'" :tabindex="section === 'danger' ? 0 : -1"
                                    @click="select('danger')"
                                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                                    :class="section === 'danger' ? 'bg-red-50 font-medium text-red-700' : 'text-red-600 hover:bg-red-50'">
                                <span>Delete website</span>
                            </button>
                        </nav>

                        <div class="mt-2 border-t border-gray-100 pt-2">
                            <p class="px-3 pb-1 pt-2 text-xs font-medium uppercase tracking-wide text-gray-500">More</p>
                            <a href="{{ route('sites.brief.edit', $site) }}"
                               class="flex min-h-[44px] items-center justify-between rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                <span>Copy assistant</span>
                            </a>
                            @if (auth()->id() === $site->user_id)
                                <a href="{{ route('sites.submissions.index', $site) }}"
                                   class="flex min-h-[44px] items-center justify-between rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                    <span>Inbox</span>
                                    @if ($unreadSubmissionsCount)
                                        <span class="rounded-full bg-brand-600 px-2 py-0.5 text-xs font-semibold text-white">{{ $unreadSubmissionsCount }}</span>
                                    @elseif ($submissionsCount)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ $submissionsCount }}</span>
                                    @endif
                                </a>
                                <a href="{{ route('support.index', ['site' => $site->uuid]) }}"
                                   class="flex min-h-[44px] items-center justify-between rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                    <span>Support</span>
                                </a>
                            @endif
                            <a href="{{ route('sites.template.edit', $site) }}"
                               class="flex min-h-[44px] items-center justify-between rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                <span>Change template</span>
                            </a>
                        </div>
                    </div>
                </aside>

                <div class="lg:col-span-3">
                    <section id="settings-general" role="tabpanel" x-show="section === 'general'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">General</h3>
                            </div>
                            <form method="POST" action="{{ route('sites.update', $site) }}" enctype="multipart/form-data" class="space-y-5 px-5 py-5">
                                @csrf
                                @method('PATCH')

                                <div>
                                    <x-input-label for="name" value="Website name" />
                                    <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $site->name)" required />
                                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="description" value="One-line description" />
                                    <x-text-input id="description" name="description" type="text" class="mt-1 block w-full" maxlength="160"
                                                  :value="old('description', $site->description)" placeholder="Shown after the page title in browser tabs" />
                                    <p class="mt-1 text-xs text-gray-500">Optional. Appears after the page title and is used as the default meta description, for example “Home — Your tagline”.</p>
                                    <x-input-error :messages="$errors->get('description')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="slug" value="Subdomain" />
                                    <div class="mt-1 flex rounded-md shadow-xs">
                                        <x-text-input id="slug" name="slug" type="text" class="block w-full rounded-r-none" :value="old('slug', $site->slug)" required />
                                        <span class="inline-flex items-center rounded-r-md border border-l-0 border-gray-300 bg-gray-50 px-3 text-sm text-gray-500">.{{ \App\Models\Site::baseDomain() }}</span>
                                    </div>
                                    <x-input-error :messages="$errors->get('slug')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="contact_email" value="Contact form recipient" />
                                    <x-text-input id="contact_email" name="contact_email" type="email" class="mt-1 block w-full"
                                                  :value="old('contact_email', $site->contact_email)" placeholder="you@example.com" />
                                    <p class="mt-1 text-xs text-gray-500">
                                        Contact form messages are always stored in the inbox. Email notifications are only sent after this address is verified.
                                    </p>
                                    @if ($site->contact_email)
                                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                                            <span class="rounded-full px-2 py-0.5 font-medium {{ $site->contactEmailIsVerified() ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-700' }}">
                                                {{ $site->contactEmailIsVerified() ? 'Verified' : 'Verification pending' }}
                                            </span>
                                            <button type="submit" form="contact-email-resend" class="rounded font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">
                                                Send verification again
                                            </button>
                                        </div>
                                    @else
                                        <p class="mt-1 text-xs text-gray-500">No contact email configured. Submissions stay in the inbox only.</p>
                                    @endif
                                    <x-input-error :messages="$errors->get('contact_email')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="favicon" value="Favicon" />
                                    <div class="mt-1 flex flex-wrap items-center gap-3">
                                        @if (! empty($site->settings['favicon']))
                                            <img src="{{ $site->settings['favicon'] }}" alt="Current favicon" class="h-8 w-8 rounded border border-gray-200 object-contain">
                                        @endif
                                        <input id="favicon" name="favicon" type="file" accept=".png,.ico,.jpg,.jpeg,.webp,.gif"
                                               class="block w-full max-w-xs text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500">Square PNG or ICO, up to 1 MB. Shown in browser tabs.</p>
                                    <x-input-error :messages="$errors->get('favicon')" class="mt-2" />
                                    @if (! empty($site->settings['favicon']))
                                        <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600">
                                            <input type="checkbox" name="remove_favicon" value="1" class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                            Remove current favicon
                                        </label>
                                    @endif
                                </div>

                                <div class="pt-1">
                                    <x-primary-button>Save settings</x-primary-button>
                                </div>
                            </form>

                            @if ($site->contact_email)
                                <form id="contact-email-resend" method="POST" action="{{ route('sites.contact-email.resend', $site) }}" class="px-5 pb-5">
                                    @csrf
                                </form>
                            @endif
                        </div>
                    </section>

                    <section id="settings-branding" role="tabpanel" x-show="section === 'branding'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">Logos</h3>
                                <p class="mt-1 text-sm text-gray-500">Replaces the brand wording in your website header and footer. PNG, JPG or WebP, up to 2 MB.</p>
                            </div>
                            <div class="space-y-6 px-5 py-5">
                                <form method="POST" action="{{ route('sites.logo.update', $site) }}" enctype="multipart/form-data" class="space-y-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="target" value="header">

                                    <x-input-label for="header_logo_file" value="Header logo" />

                                    <div class="flex flex-wrap items-center gap-3">
                                        @if (! empty($site->settings['logo']))
                                            <img src="{{ $site->settings['logo'] }}" alt="Current header logo" class="h-10 w-auto max-w-[12rem] rounded border border-gray-200 object-contain">
                                        @endif
                                        <input id="header_logo_file" name="file" type="file" accept=".png,.jpg,.jpeg,.webp"
                                               class="block w-full max-w-xs text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                                    </div>

                                    <p class="text-xs text-gray-500">Shown in the site header and used in the footer when no footer logo is set.</p>
                                    @if (old('target', 'header') === 'header')
                                        <x-input-error :messages="$errors->get('file')" class="mt-1" />
                                    @endif

                                    @if (! empty($site->settings['logo']))
                                        <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                                            <input type="checkbox" name="remove" value="1" class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                            Remove current header logo
                                        </label>
                                    @endif

                                    <div>
                                        <x-primary-button>Save header logo</x-primary-button>
                                    </div>
                                </form>

                                <form method="POST" action="{{ route('sites.logo.update', $site) }}" enctype="multipart/form-data" class="space-y-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="target" value="footer">

                                    <x-input-label for="footer_logo_file" value="Footer logo" />

                                    <div class="flex flex-wrap items-center gap-3">
                                        @if (! empty($site->settings['footer_logo']))
                                            <img src="{{ $site->settings['footer_logo'] }}" alt="Current footer logo" class="h-10 w-auto max-w-[12rem] rounded border border-gray-200 object-contain">
                                        @endif
                                        <input id="footer_logo_file" name="file" type="file" accept=".png,.jpg,.jpeg,.webp"
                                               class="block w-full max-w-xs text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                                    </div>

                                    <p class="text-xs text-gray-500">Leave empty to use the header logo.</p>
                                    @if (old('target') === 'footer')
                                        <x-input-error :messages="$errors->get('file')" class="mt-1" />
                                    @endif

                                    @if (! empty($site->settings['footer_logo']))
                                        <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                                            <input type="checkbox" name="remove" value="1" class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                            Remove current footer logo
                                        </label>
                                    @endif

                                    <div>
                                        <x-primary-button>Save footer logo</x-primary-button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </section>

                    <section id="settings-domain" role="tabpanel" x-show="section === 'domain'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                                <div>
                                    <h3 class="font-semibold text-gray-900">Custom domain</h3>
                                    <p class="mt-1 text-sm text-gray-500">Connect your own domain, for example shop.yourbrand.com.</p>
                                </div>
                                @if ($site->custom_domain)
                                    <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $site->domain_status === 'active' ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-700' }}">
                                        {{ $site->domain_status === 'active' ? 'Active' : ($site->domain_verified_at ? 'Awaiting activation' : 'Pending verification') }}
                                    </span>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('sites.update', $site) }}" class="space-y-4 px-5 py-5">
                                @csrf
                                @method('PATCH')

                                <input type="hidden" name="name" value="{{ $site->name }}">
                                <input type="hidden" name="description" value="{{ $site->description }}">
                                <input type="hidden" name="slug" value="{{ $site->slug }}">
                                <input type="hidden" name="contact_email" value="{{ $site->contact_email }}">

                                @if ($allowsCustomDomain || $site->custom_domain)
                                    <div>
                                        <x-input-label for="custom_domain" value="Domain" />
                                        <x-text-input id="custom_domain" name="custom_domain" type="text" class="mt-1 block w-full"
                                                      :value="old('custom_domain', $site->custom_domain)" placeholder="example.com" />
                                        <x-input-error :messages="$errors->get('custom_domain')" class="mt-2" />
                                        <p class="mt-1 text-xs text-gray-500">Spaces, paths and https:// are removed automatically.</p>
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        <x-primary-button>Save domain</x-primary-button>
                                        @if ($allowsCustomDomain)
                                            <a href="{{ route('sites.domains.buy.search', $site) }}"
                                               class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                                Buy a domain
                                            </a>
                                        @endif
                                    </div>
                                @else
                                    <div role="status" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                        Custom domains are available on paid plans.
                                        <a href="{{ route('billing.index') }}" class="font-medium underline">Upgrade your plan</a>
                                        to connect one.
                                    </div>
                                @endif
                            </form>

                            @if ($site->custom_domain)
                                <div class="space-y-3 border-t border-gray-100 bg-gray-50 px-5 py-5 text-sm text-gray-600">
                                    @if ($site->domain_status === 'active')
                                        <p class="text-green-700">Active since {{ ($site->tls_provisioned_at ?? $site->domain_verified_at)?->translatedFormat('M j, Y H:i') }}. Live at
                                            <a href="{{ $site->primaryUrl() }}" target="_blank" rel="noopener" class="rounded underline underline-offset-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">{{ $site->primaryUrl() }}</a>.
                                        </p>
                                    @elseif ($site->domain_verified_at)
                                        <p class="text-amber-700">DNS verified. We are issuing the TLS certificate automatically. The site stays available on {{ $site->subdomainUrl() }} until activation.</p>
                                    @else
                                        <p class="text-amber-700">Waiting for DNS. The site stays available on {{ $site->subdomainUrl() }}.</p>

                                        @php
                                            $nameservers = \App\Models\Site::nameservers();
                                            $serverIp = \App\Models\Site::serverIp();
                                        @endphp
                                        @if ($nameservers)
                                            <div class="rounded-md border border-gray-200 bg-white px-3 py-3">
                                                <p class="font-medium text-gray-900">Point your nameservers to Cachecool</p>
                                                <p class="mt-1">At your registrar, replace the nameservers with:</p>
                                                <code class="mt-1 block rounded bg-gray-50 px-2 py-1 text-xs text-gray-800">
                                                    @foreach ($nameservers as $nameserver)
                                                        <span class="block">{{ $nameserver }}</span>
                                                    @endforeach
                                                </code>
                                                <p class="mt-2 text-xs text-amber-700">Cachecool will manage all DNS records for this domain. Use this for new or parked domains; existing email or other DNS records will stop resolving.</p>
                                            </div>
                                        @endif

                                        <details class="rounded-md border border-gray-200 bg-white px-3 py-2">
                                            <summary class="cursor-pointer text-sm font-medium text-gray-700">Prefer to keep your own DNS?</summary>
                                            <ol class="list-decimal space-y-2 pl-5 pt-2">
                                                <li>
                                                    Point the <span class="font-medium">A/AAAA record</span> for <span class="font-medium">{{ $site->custom_domain }}</span>
                                                    and <span class="font-medium">www.{{ $site->custom_domain }}</span> to this server @if ($serverIp)<span class="font-medium">{{ $serverIp }}</span>@else this server @endif.
                                                </li>
                                                <li>
                                                    Add this TXT record:
                                                    <code class="mt-1 block break-all rounded bg-gray-50 px-2 py-1 text-xs text-gray-800">_cachecool.{{ $site->custom_domain }} = {{ $site->verificationToken() }}</code>
                                                </li>
                                                <li>Wait for DNS to propagate, then press “Verify domain now”.</li>
                                            </ol>
                                        </details>

                                        <p class="text-xs text-gray-500">We re-check pending domains every few minutes.</p>
                                    @endif

                                    <div class="flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('sites.domain.verify', $site) }}">
                                            @csrf
                                            <x-secondary-button type="submit">Verify domain now</x-secondary-button>
                                        </form>
                                        <form method="POST" action="{{ route('sites.domain.destroy', $site) }}" onsubmit="return confirm('Detach {{ addslashes($site->custom_domain) }}? The site will stay available on {{ $site->subdomainUrl() }}.')">
                                            @csrf
                                            @method('DELETE')
                                            <x-danger-button type="submit">Detach domain</x-danger-button>
                                        </form>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </section>

                    <section id="settings-pages" role="tabpanel" x-show="section === 'pages'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4">
                                <div>
                                    <h3 class="font-semibold text-gray-900">Template</h3>
                                    <p class="mt-1 text-sm text-gray-500">Changing the template resets pages, content and per-page SEO.</p>
                                </div>
                                <a href="{{ route('sites.template.edit', $site) }}"
                                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                    Change template
                                </a>
                            </div>
                            <div class="flex items-start gap-4 px-5 py-5">
                                @if (! empty($template['thumbnail']))
                                    <img src="{{ $template['thumbnail'] }}" alt="" class="h-16 w-24 shrink-0 rounded-md border border-gray-200 object-cover object-top">
                                @else
                                    <span class="flex h-16 w-24 shrink-0 items-center justify-center rounded-md border border-gray-200 bg-gray-100 text-sm font-semibold text-gray-400">
                                        {{ \Illuminate\Support\Str::upper(substr($template['name'] ?? $site->template_slug, 0, 2)) }}
                                    </span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold text-gray-900">{{ $template['name'] ?? $site->template_slug }}</p>
                                        @if (! empty($template['category']))
                                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">{{ $template['category'] }}</span>
                                        @endif
                                    </div>
                                    @if (! empty($template['description']))
                                        <p class="mt-1 text-sm text-gray-500">{{ $template['description'] }}</p>
                                    @endif
                                    <p class="mt-2 text-xs font-medium uppercase tracking-wide text-gray-500">
                                        {{ $site->pages->count() }} {{ \Illuminate\Support\Str::plural('page', $site->pages->count()) }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">Pages</h3>
                                <p class="mt-1 text-sm text-gray-500">Published pages are visible on your website and appear in the sitemap.</p>
                            </div>
                            <div class="px-5 py-5">
                                <ul class="divide-y divide-gray-100">
                                    @foreach ($site->pages as $page)
                                        <li class="space-y-3 py-4">
                                            <div class="flex flex-wrap items-center justify-between gap-3">
                                                <label class="flex items-center gap-3 text-sm">
                                                    <input form="publish-form" type="checkbox" name="published_pages[]" value="{{ $page->id }}"
                                                           @checked($page->is_published)
                                                           class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                                    <span>
                                                        <span class="font-medium text-gray-900">{{ $page->title }}</span>
                                                        <span class="ml-2 text-gray-500">{{ $page->path }}</span>
                                                    </span>
                                                </label>
                                                <a href="{{ route('sites.editor', [$site, $page]) }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Edit</a>
                                            </div>

                                            <div class="flex flex-wrap items-end gap-2">
                                                <form method="POST" action="{{ route('sites.pages.update', [$site, $page]) }}" class="flex flex-wrap items-end gap-2">
                                                    @csrf
                                                    @method('PATCH')
                                                    <div>
                                                        <label for="page-title-{{ $page->id }}" class="mb-1 block text-xs text-gray-500">Title</label>
                                                        <input id="page-title-{{ $page->id }}" name="title" type="text" required maxlength="100"
                                                               value="{{ $page->title }}"
                                                               class="min-h-[44px] rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                    </div>
                                                    <div>
                                                        <label for="page-path-{{ $page->id }}" class="mb-1 block text-xs text-gray-500">Path</label>
                                                        <input id="page-path-{{ $page->id }}" name="path" type="text" required maxlength="100"
                                                               value="{{ $page->path }}" @disabled($page->path === '/')
                                                               class="min-h-[44px] w-48 rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500 disabled:bg-gray-100 disabled:text-gray-500">
                                                    </div>
                                                    <x-secondary-button type="submit">Save page</x-secondary-button>
                                                </form>

                                                <form method="POST" action="{{ route('sites.pages.duplicate', [$site, $page]) }}">
                                                    @csrf
                                                    <x-secondary-button type="submit">Duplicate</x-secondary-button>
                                                </form>

                                                @if ($page->path !== '/')
                                                    <form method="POST" action="{{ route('sites.pages.destroy', [$site, $page]) }}"
                                                          onsubmit="return confirm('Delete the {{ addslashes($page->title) }} page?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <x-danger-button type="submit">Delete</x-danger-button>
                                                    </form>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>

                            <form id="publish-form" method="POST" action="{{ route('sites.pages.publish', $site) }}" class="border-t border-gray-100 px-5 py-4">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="_cc_visibility" value="1">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-sm text-gray-500">Checked pages are visible on the website and in the sitemap.</p>
                                    <x-primary-button>Save visibility</x-primary-button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <section id="settings-seo" role="tabpanel" x-show="section === 'seo'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">Search and AI</h3>
                                <p class="mt-1 text-sm text-gray-500">Controls for search crawlers, structured data and AI assistants.</p>
                            </div>
                            <form method="POST" action="{{ route('sites.seo.update', $site) }}" class="space-y-4 px-5 py-5">
                                @csrf
                                @method('PATCH')

                                <label class="flex items-start gap-3 text-sm">
                                    <input type="checkbox" name="seo_json_ld" value="1"
                                           @checked(old('seo_json_ld', $siteSeo['json_ld']))
                                           class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                    <span>
                                        <span class="font-medium text-gray-900">JSON-LD structured data</span>
                                        <span class="mt-0.5 block text-gray-500">Adds machine-readable website and page details to every page.</span>
                                    </span>
                                </label>

                                <label class="flex items-start gap-3 text-sm">
                                    <input type="checkbox" name="seo_llms_txt" value="1"
                                           @checked(old('seo_llms_txt', $siteSeo['llms_txt']))
                                           class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                    <span>
                                        <span class="font-medium text-gray-900">llms.txt</span>
                                        <span class="mt-0.5 block text-gray-500">Publishes <code class="font-mono">/llms.txt</code> with a summary and links to your pages.</span>
                                    </span>
                                </label>

                                <label class="flex items-start gap-3 text-sm">
                                    <input type="checkbox" name="seo_sitemap" value="1"
                                           @checked(old('seo_sitemap', $siteSeo['sitemap']))
                                           class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                    <span>
                                        <span class="font-medium text-gray-900">XML sitemap</span>
                                        <span class="mt-0.5 block text-gray-500">Publishes <code class="font-mono">/sitemap.xml</code> and lists it in robots.txt.</span>
                                    </span>
                                </label>

                                <label class="flex items-start gap-3 text-sm">
                                    <input type="checkbox" name="seo_sitemap_index" value="1"
                                           @checked(old('seo_sitemap_index', $siteSeo['sitemap_index']))
                                           class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                    <span>
                                        <span class="font-medium text-gray-900">Sitemap index</span>
                                        <span class="mt-0.5 block text-gray-500">Serves <code class="font-mono">/sitemap.xml</code> as an index pointing to <code class="font-mono">/sitemap-pages.xml</code>.</span>
                                    </span>
                                </label>

                                <div class="pt-1">
                                    <x-primary-button>Save search settings</x-primary-button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <section id="settings-privacy" role="tabpanel" x-show="section === 'privacy'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">Cookie consent</h3>
                                <p class="mt-1 text-sm text-gray-500">Show a small banner on every page until a visitor accepts. Their choice is stored in the browser; no cookie is set.</p>
                            </div>
                            <form method="POST" action="{{ route('sites.cookie.update', $site) }}" class="space-y-5 px-5 py-5">
                                @csrf
                                @method('PATCH')

                                <label class="flex items-start gap-3 text-sm">
                                    <input type="checkbox" name="cookie_consent_enabled" value="1"
                                           @checked(old('cookie_consent_enabled', $cookieConsent['enabled']))
                                           class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                    <span>
                                        <span class="font-medium text-gray-900">Show a cookie consent banner</span>
                                        <span class="mt-0.5 block text-gray-500">The banner stays hidden after the visitor accepts.</span>
                                    </span>
                                </label>

                                <div>
                                    <x-input-label for="cookie_consent_message" value="Message" />
                                    <textarea id="cookie_consent_message" name="cookie_consent_message" rows="3" maxlength="500"
                                              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('cookie_consent_message', $cookieConsent['message']) }}</textarea>
                                    <p class="mt-1 text-xs text-gray-500">Keep it short. The default text is used when this is empty.</p>
                                    <x-input-error :messages="$errors->get('cookie_consent_message')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="cookie_consent_accept_label" value="Accept button label" />
                                    <x-text-input id="cookie_consent_accept_label" name="cookie_consent_accept_label" type="text" maxlength="40" class="mt-1 block w-full"
                                                  :value="old('cookie_consent_accept_label', $cookieConsent['accept_label'])" placeholder="Accept" />
                                    <x-input-error :messages="$errors->get('cookie_consent_accept_label')" class="mt-2" />
                                </div>

                                <div class="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <x-input-label for="cookie_consent_policy_url" value="Policy URL" />
                                        <x-text-input id="cookie_consent_policy_url" name="cookie_consent_policy_url" type="text" maxlength="2048" class="mt-1 block w-full"
                                                      :value="old('cookie_consent_policy_url', $cookieConsent['policy_url'])" placeholder="/cookies or https://example.com/cookies" />
                                        <p class="mt-1 text-xs text-gray-500">Optional. Leave blank to hide the policy link.</p>
                                        <x-input-error :messages="$errors->get('cookie_consent_policy_url')" class="mt-2" />
                                    </div>
                                    <div>
                                        <x-input-label for="cookie_consent_policy_label" value="Policy link label" />
                                        <x-text-input id="cookie_consent_policy_label" name="cookie_consent_policy_label" type="text" maxlength="60" class="mt-1 block w-full"
                                                      :value="old('cookie_consent_policy_label', $cookieConsent['policy_label'])" placeholder="Cookie policy" />
                                        <x-input-error :messages="$errors->get('cookie_consent_policy_label')" class="mt-2" />
                                    </div>
                                </div>

                                <div class="pt-1">
                                    <x-primary-button>Save cookie consent</x-primary-button>
                                </div>
                            </form>
                        </div>

                        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="border-b border-gray-100 px-5 py-4">
                                <h3 class="font-semibold text-gray-900">Custom code</h3>
                                <p class="mt-1 text-sm text-gray-500">Add meta tags, analytics or other HTML to every page. This code runs on your website only.</p>
                            </div>
                            <form method="POST" action="{{ route('sites.custom-code.update', $site) }}" class="space-y-5 px-5 py-5">
                                @csrf
                                @method('PATCH')

                                <div>
                                    <x-input-label for="custom_code_head" value="Head code" />
                                    <textarea id="custom_code_head" name="custom_code_head" rows="8" maxlength="{{ \App\Support\CustomCode::MAX_LENGTH }}" spellcheck="false"
                                              class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('custom_code_head', $customCode['head']) }}</textarea>
                                    <p class="mt-1 text-xs text-gray-500">Inserted before <code class="font-mono">&lt;/head&gt;</code>. Use for meta tags, styles or analytics.</p>
                                    <x-input-error :messages="$errors->get('custom_code_head')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="custom_code_body" value="Body code" />
                                    <textarea id="custom_code_body" name="custom_code_body" rows="8" maxlength="{{ \App\Support\CustomCode::MAX_LENGTH }}" spellcheck="false"
                                              class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('custom_code_body', $customCode['body']) }}</textarea>
                                    <p class="mt-1 text-xs text-gray-500">Inserted before <code class="font-mono">&lt;/body&gt;</code> on every page.</p>
                                    <x-input-error :messages="$errors->get('custom_code_body')" class="mt-2" />
                                </div>

                                <div role="note" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                    Only paste code you understand and trust. Custom code can change how the page looks, track visitors or expose data.
                                </div>

                                <div class="pt-1">
                                    <x-primary-button>Save custom code</x-primary-button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <section id="settings-danger" role="tabpanel" x-show="section === 'danger'" x-cloak class="space-y-6">
                        <div class="rounded-lg border border-red-200 bg-white shadow-xs">
                            <div class="border-b border-red-100 px-5 py-4">
                                <h3 class="font-semibold text-red-700">Delete website</h3>
                                <p class="mt-1 text-sm text-gray-500">Removes pages, uploaded images and form submissions. This cannot be undone.</p>
                            </div>
                            <form method="POST" action="{{ route('sites.destroy', $site) }}" class="px-5 py-5"
                                  onsubmit="return confirm('Delete {{ addslashes($site->name) }}? This cannot be undone.')">
                                @csrf
                                @method('DELETE')
                                <x-danger-button>Delete website</x-danger-button>
                            </form>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
