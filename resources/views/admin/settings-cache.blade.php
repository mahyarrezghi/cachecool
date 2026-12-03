<div class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-xs">
            <p class="text-xs uppercase tracking-wide text-gray-500">Cache status</p>
            <p class="mt-2 flex items-center gap-2 text-lg font-semibold">
                <span class="h-2 w-2 rounded-full {{ $cacheEnabled ? 'bg-green-500' : 'bg-gray-400' }}"></span>
                <span class="{{ $cacheEnabled ? 'text-green-700' : 'text-gray-600' }}">{{ $cacheEnabled ? 'Enabled' : 'Disabled' }}</span>
            </p>
            <p class="mt-1 text-xs text-gray-500">Cache-Control max-age {{ $cacheMaxAge }}s</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-xs">
            <p class="text-xs uppercase tracking-wide text-gray-500">Cached files</p>
            <p class="mt-2 text-3xl font-semibold text-gray-900">{{ number_format($cacheTotals['files']) }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-xs">
            <p class="text-xs uppercase tracking-wide text-gray-500">Cache size</p>
            <p class="mt-2 text-3xl font-semibold text-gray-900">{{ \App\Support\Format::fileSize($cacheTotals['bytes']) }}</p>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-xs">
            <p class="text-xs uppercase tracking-wide text-gray-500">Cached hosts</p>
            <p class="mt-2 text-3xl font-semibold text-gray-900">{{ number_format($cacheTotals['hosts']) }}</p>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-lg border border-gray-200 bg-white shadow-xs lg:col-span-2">
            <div class="border-b border-gray-100 px-5 py-4">
                <h3 class="font-semibold text-gray-900">Static cache</h3>
                <p class="mt-1 text-sm text-gray-500">
                    Published pages are rendered to disk and served without re-rendering. Disabling clears all files and renders dynamically.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.settings.cache.update') }}" class="space-y-5 px-5 py-5">
                @csrf

                <label class="flex items-start gap-3">
                    <input type="checkbox" name="enabled" value="1" @checked($cacheEnabled)
                           class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                    <span class="text-sm">
                        <span class="block font-medium text-gray-900">Enable static page cache</span>
                        <span class="block text-gray-500">Serve published pages from pre-rendered HTML files.</span>
                    </span>
                </label>

                <div class="max-w-xs">
                    <x-input-label for="max_age" value="Browser cache max-age (seconds)" />
                    <x-text-input id="max_age" name="max_age" type="number" min="0" max="86400" class="mt-1 block w-full"
                                  :value="old('max_age', $cacheMaxAge)" required />
                    <x-input-error :messages="$errors->get('max_age')" class="mt-2" />
                </div>

                <div class="pt-1">
                    <x-primary-button>Save cache settings</x-primary-button>
                </div>
            </form>
        </div>

        <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
            <div class="border-b border-gray-100 px-5 py-4">
                <h3 class="font-semibold text-gray-900">Maintenance</h3>
                <p class="mt-1 text-sm text-gray-500">Rebuild warms every published page. Clearing only removes files; they regenerate on the next visit.</p>
            </div>
            <div class="space-y-3 px-5 py-5">
                <form method="POST" action="{{ route('admin.settings.cache.rebuild') }}"
                      onsubmit="return confirm('Rebuild the cache for every website?')">
                    @csrf
                    <x-secondary-button type="submit" class="w-full justify-center">Rebuild all caches</x-secondary-button>
                </form>
                <form method="POST" action="{{ route('admin.settings.cache.clear') }}"
                      onsubmit="return confirm('Clear the cache for every website?')">
                    @csrf
                    <x-danger-button class="w-full justify-center">Clear all caches</x-danger-button>
                </form>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
        <div class="border-b border-gray-100 px-5 py-4">
            <h3 class="font-semibold text-gray-900">Cache per website</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-medium">Website</th>
                        <th scope="col" class="px-5 py-3 font-medium">Cached files</th>
                        <th scope="col" class="px-5 py-3 font-medium">Size</th>
                        <th scope="col" class="px-5 py-3 font-medium">Last built</th>
                        <th scope="col" class="px-5 py-3 font-medium">Published pages</th>
                        <th scope="col" class="px-5 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($cacheSites as $row)
                        @php($site = $row['site'])
                        <tr>
                            <td class="px-5 py-3">
                                <p class="font-medium text-gray-900">{{ $site->name }}</p>
                                <p class="mt-0.5 text-xs text-gray-500">{{ $site->subdomainUrl() }}</p>
                                <p class="text-xs text-gray-600">{{ $site->user?->email }}</p>
                            </td>
                            <td class="px-5 py-3 text-gray-700">
                                {{ number_format($row['stats']['files']) }}
                                <span class="text-xs text-gray-600">/ {{ $row['stats']['hosts'] }} hosts</span>
                            </td>
                            <td class="px-5 py-3 text-gray-700">{{ \App\Support\Format::fileSize($row['stats']['bytes']) }}</td>
                            <td class="px-5 py-3 text-gray-500">
                                {{ $row['stats']['last_modified'] ? \Illuminate\Support\Carbon::createFromTimestamp($row['stats']['last_modified'])->diffForHumans() : '—' }}
                            </td>
                            <td class="px-5 py-3 text-gray-700">{{ $row['published'] }}</td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('admin.settings.cache.sites.rebuild', $site) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Rebuild</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.settings.cache.sites.clear', $site) }}"
                                          onsubmit="return confirm('Clear the cache for {{ addslashes($site->name) }}?')">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-red-200 px-2.5 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">Clear</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-gray-500">No websites yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
