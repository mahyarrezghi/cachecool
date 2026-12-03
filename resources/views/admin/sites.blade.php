<x-app-layout>
    <x-slot name="title">All websites</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">All websites</h2>
                <p class="mt-1 text-sm text-gray-500">Every site on the platform, including domains and owners.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label for="site-search" class="sr-only">Search websites</label>
                <input id="site-search" name="q" type="search" value="{{ $search }}" placeholder="Search name, subdomain, domain or owner"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                <x-secondary-button type="submit">Search</x-secondary-button>
                @if ($search !== '')
                    <a href="{{ route('admin.sites.index') }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                @endif
            </form>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Website</th>
                                <th scope="col" class="px-5 py-3 font-medium">Owner</th>
                                <th scope="col" class="px-5 py-3 font-medium">Domain</th>
                                <th scope="col" class="px-5 py-3 font-medium">Pages</th>
                                <th scope="col" class="px-5 py-3 font-medium">Created</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($sites as $site)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $site->name }}</p>
                                        <p class="mt-0.5 text-xs text-gray-500">{{ $site->subdomainUrl() }}</p>
                                    </td>
                                    <td class="px-5 py-3">
                                        <p class="text-gray-900">{{ $site->user?->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $site->user?->email }}</p>
                                    </td>
                                    <td class="px-5 py-3">
                                        @if ($site->custom_domain)
                                            <span class="inline-flex items-center gap-1.5">
                                                <span class="h-1.5 w-1.5 rounded-full {{ $site->domain_status === 'active' ? 'bg-green-500' : 'bg-amber-400' }}"></span>
                                                <span class="text-gray-900">{{ $site->custom_domain }}</span>
                                            </span>
                                            <p class="mt-0.5 text-xs text-gray-500">{{ $site->domain_status === 'active' ? 'Active' : ($site->domain_verified_at ? 'Awaiting activation' : 'Pending verification') }}</p>
                                        @else
                                            <span class="text-gray-500">—</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">{{ $site->pages_count }}</td>
                                    <td class="px-5 py-3 text-gray-500">{{ $site->created_at->translatedFormat('M j, Y') }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <div class="flex justify-end gap-2">
                                            <a href="{{ route('sites.editor', $site) }}" class="rounded font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Edit</a>
                                            <a href="{{ route('sites.show', $site) }}" class="rounded font-medium text-gray-600 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Settings</a>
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

            {{ $sites->links() }}
        </div>
    </div>
</x-app-layout>
