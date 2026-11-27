<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Your websites</h2>
                <p class="mt-1 text-sm text-gray-500">Create a site from a template, edit its content and connect a domain.</p>
            </div>
            @if ($canCreate)
                <a href="{{ route('sites.create') }}"
                   class="inline-flex min-h-[40px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    New website
                </a>
            @else
                <a href="{{ route('billing.index') }}"
                   class="inline-flex min-h-[40px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    Upgrade to add more
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-5 py-4 shadow-sm">
                <div>
                    <p class="text-xs uppercase tracking-wide text-gray-500">Current plan</p>
                    <p class="mt-1 font-semibold text-gray-900">
                        {{ $plan?->name ?? 'Unlimited' }}
                        <span class="ml-2 text-sm font-normal text-gray-500">
                            {{ $usage['used'] }} / {{ $usage['max'] ?? '∞' }} websites
                        </span>
                    </p>
                </div>
                <a href="{{ route('billing.index') }}"
                   class="inline-flex min-h-[36px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    Manage plan
                </a>
            </div>

            @if ($sites->isEmpty())
                <div class="rounded-lg border border-dashed border-gray-300 bg-white p-12 text-center">
                    <h3 class="text-lg font-semibold text-gray-900">No websites yet</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm text-gray-500">
                        Pick one of the installed HTML templates and you can start editing text, images and links in a couple of minutes.
                    </p>
                    <a href="{{ route('sites.create') }}"
                       class="mt-6 inline-flex min-h-[40px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        Create your first website
                    </a>
                </div>
            @else
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($sites as $site)
                        <div class="flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                            <div class="border-b border-gray-100 bg-gray-50 px-5 py-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h3 class="font-semibold text-gray-900">{{ $site->name }}</h3>
                                        <p class="mt-1 truncate text-xs text-gray-500">{{ $site->primaryUrl() }}</p>
                                    </div>
                                    <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">
                                        {{ $templates[$site->template_slug]['name'] ?? $site->template_slug }}
                                    </span>
                                </div>
                            </div>
                            <div class="flex flex-1 flex-col justify-between gap-4 px-5 py-4">
                                <dl class="grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">Pages</dt>
                                        <dd class="mt-1 font-medium text-gray-900">{{ $site->pages_count }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">Custom domain</dt>
                                        <dd class="mt-1 truncate font-medium {{ $site->domain_status === 'active' ? 'text-green-700' : 'text-gray-500' }}">
                                            {{ $site->custom_domain ?: '—' }}
                                        </dd>
                                    </div>
                                </dl>
                                <div class="flex flex-wrap gap-2">
                                    @if ($copyAssistantEnabled && ! ($briefComplete[$site->id] ?? false))
                                        <a href="{{ route('sites.brief.edit', $site) }}"
                                           class="inline-flex min-h-[36px] items-center rounded-md border border-amber-300 bg-amber-50 px-3 py-1.5 text-sm font-medium text-amber-800 hover:bg-amber-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Copy needed</a>
                                    @endif
                                    <a href="{{ route('sites.editor', $site) }}"
                                       class="inline-flex min-h-[36px] items-center rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit</a>
                                    <a href="{{ route('sites.show', $site) }}"
                                       class="inline-flex min-h-[36px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Settings</a>
                                    <a href="{{ $site->primaryUrl() }}" target="_blank" rel="noopener"
                                       class="inline-flex min-h-[36px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Open</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($sites->hasPages())
                    <div class="pt-2">
                        {{ $sites->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
