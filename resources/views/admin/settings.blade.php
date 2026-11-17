<x-app-layout>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Platform settings</h2>
                <p class="mt-1 text-sm text-gray-500">Domains used for customer websites.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Sites domain</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        Every website gets a subdomain on this domain. The admin app itself stays on
                        <code class="rounded bg-gray-100 px-1">{{ \App\Models\Site::appHost() }}</code>.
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

                    <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-600">
                        <p class="font-medium text-gray-900">Example URLs</p>
                        <p class="mt-1">Current site with slug <code class="rounded bg-white px-1">acme</code>:
                            <span class="font-medium text-gray-900">{{ \App\Models\Site::urlFor('acme.'.$sitesDomain) }}</span>
                        </p>
                        <p class="mt-2 text-xs text-gray-500">
                            Point <code class="rounded bg-white px-1">*.{{ $sitesDomain }}</code> (wildcard subdomain) at this app's
                            <code class="rounded bg-white px-1">public</code> directory, and make sure TLS covers the wildcard.
                            Changing this only affects generated URLs and host matching — previously cached host lookups expire within two minutes.
                        </p>
                    </div>

                    <div class="pt-1">
                        <x-primary-button>Save settings</x-primary-button>
                    </div>
                </form>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Static page cache</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        Published pages are rendered to static HTML files and served without re-rendering. Caches rebuild automatically
                        on the next visit after an edit; use this if you changed templates or need a clean slate.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3 px-5 py-5">
                    <form method="POST" action="{{ route('admin.settings.static-cache.clear') }}">
                        @csrf
                        <x-secondary-button>Clear all static caches</x-secondary-button>
                    </form>
                    <code class="rounded bg-gray-100 px-2 py-1 text-xs text-gray-600">php artisan sites:static-cache</code>
                    <code class="rounded bg-gray-100 px-2 py-1 text-xs text-gray-600">php artisan sites:static-cache --clear</code>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
