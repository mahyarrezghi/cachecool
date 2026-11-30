<x-app-layout>
    <x-slot name="title">Admin overview</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Admin overview</h2>
                <p class="mt-1 text-sm text-gray-500">Everything on the platform at a glance.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Customers</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $usersCount }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Websites</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $sitesCount }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Verified domains</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $verifiedDomains }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Published pages</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $publishedPages }}</p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Active paid plans</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $activeSubscriptions }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Monthly recurring revenue</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ \App\Support\Format::money($mrrCents, \App\Support\Format::currency()) }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Pending invoices</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-900">{{ $pendingInvoices }}</p>
                </div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Newest websites</h3>
                    <a href="{{ route('admin.sites.index') }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">View all</a>
                </div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($recentSites as $site)
                        <li class="flex items-center justify-between gap-3 px-5 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-gray-900">{{ $site->name }}</p>
                                <p class="truncate text-xs text-gray-500">{{ $site->subdomainUrl() }} · {{ $site->user?->email }}</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2 text-xs">
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-600">{{ $site->pages_count }} pages</span>
                                <a href="{{ route('sites.editor', $site) }}" class="rounded font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Edit</a>
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-gray-500">No websites yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
