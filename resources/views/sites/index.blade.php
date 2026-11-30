<x-app-layout>
    <x-slot name="title">Your websites</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Your websites</h2>
                <p class="mt-1 text-sm text-gray-500">Create a site from a template, edit its content and connect a domain.</p>
            </div>
            @if ($canCreate)
                <a href="{{ route('sites.create') }}"
                   class="inline-flex min-h-[44px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    New website
                </a>
            @else
                <a href="{{ route('billing.index') }}"
                   class="inline-flex min-h-[44px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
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
                    @if ($usage['max'])
                        <div class="mt-3 w-full max-w-xs">
                            <div class="h-1.5 overflow-hidden rounded-full bg-gray-100"
                                 role="progressbar" aria-valuenow="{{ $usage['used'] }}" aria-valuemin="0" aria-valuemax="{{ $usage['max'] }}" aria-label="Website usage">
                                <div class="h-full rounded-full {{ $usage['used'] >= $usage['max'] ? 'bg-amber-500' : 'bg-brand-600' }}" style="width: {{ $usage['percent'] }}%"></div>
                            </div>
                            @if ($usage['used'] >= $usage['max'])
                                <p class="mt-2 text-xs text-amber-800">
                                    You have reached your plan limit.
                                    <a href="{{ route('billing.index') }}" class="font-medium underline underline-offset-2 hover:text-amber-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Upgrade to add more</a>.
                                </p>
                            @endif
                        </div>
                    @endif
                </div>
                <a href="{{ route('billing.index') }}"
                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    Manage plan
                </a>
            </div>

            @if ($sites->isEmpty())
                <div class="rounded-lg border border-dashed border-gray-300 bg-white p-12 text-center">
                    <h3 class="text-lg font-semibold text-gray-900">No websites yet</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm text-gray-500">
                        Pick one of the installed HTML templates and you can start editing text, images and links in a couple of minutes.
                    </p>
                    @if ($canCreate)
                        <a href="{{ route('sites.create') }}"
                           class="mt-6 inline-flex min-h-[44px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Create your first website
                        </a>
                    @else
                        <a href="{{ route('billing.index') }}"
                           class="mt-6 inline-flex min-h-[44px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Upgrade to add more
                        </a>
                    @endif
                </div>
            @else
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($sites as $site)
                        @php
                            $thumbnail = $templates[$site->template_slug]['thumbnail'] ?? null;
                            $siteUrl = $site->primaryUrl();
                            $siteHost = preg_replace('#^https?://#', '', $siteUrl);
                            $domainActive = $site->domainIsActive();
                        @endphp
                        <article class="flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                            @if ($thumbnail)
                                <img src="{{ $thumbnail }}" alt="" width="640" height="360" loading="lazy"
                                     class="h-36 w-full object-cover object-top">
                            @endif
                            <div class="flex flex-1 flex-col gap-4 px-5 py-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h3 class="truncate font-semibold text-gray-900">{{ $site->name }}</h3>
                                        <a href="{{ $siteUrl }}" target="_blank" rel="noopener"
                                           class="mt-1 inline-flex min-w-0 items-center gap-1 rounded text-xs text-gray-500 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                            <span class="truncate">{{ $siteHost }}</span>
                                            <svg class="h-3 w-3 shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path d="M11 3a1 1 0 100 2h2.586l-6.293 6.293a1 1 0 101.414 1.414L15 6.414V9a1 1 0 102 0V4a1 1 0 00-1-1h-5z" />
                                                <path d="M5 5a2 2 0 00-2 2v8a2 2 0 002 2h8a2 2 0 002-2v-3a1 1 0 10-2 0v3H5V7h3a1 1 0 000-2H5z" />
                                            </svg>
                                            <span class="sr-only">(opens in a new tab)</span>
                                        </a>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">
                                        {{ $templates[$site->template_slug]['name'] ?? $site->template_slug }}
                                    </span>
                                </div>

                                <dl class="grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">Pages</dt>
                                        <dd class="mt-1 font-medium text-gray-900">{{ $site->pages_count }}</dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt class="text-xs uppercase tracking-wide text-gray-500">Custom domain</dt>
                                        <dd class="mt-1">
                                            @if ($site->custom_domain)
                                                <span class="flex items-center gap-1.5 font-medium text-gray-900">
                                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $domainActive ? 'bg-green-500' : 'bg-amber-400' }}"></span>
                                                    <span class="truncate" title="{{ $site->custom_domain }}">{{ $site->custom_domain }}</span>
                                                </span>
                                                <span class="mt-0.5 block text-xs {{ $domainActive ? 'text-green-700' : 'text-amber-700' }}">{{ $domainActive ? 'Active' : 'Pending' }}</span>
                                            @else
                                                <span class="font-medium text-gray-500">Not connected</span>
                                            @endif
                                        </dd>
                                    </div>
                                </dl>

                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                    @if ($site->unread_submissions_count > 0)
                                        <a href="{{ route('sites.submissions.index', $site) }}"
                                           class="inline-flex min-h-[44px] items-center rounded-full bg-brand-50 px-3 py-1 font-medium text-brand-700 hover:bg-brand-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                            {{ $site->unread_submissions_count }} new {{ \Illuminate\Support\Str::plural('message', $site->unread_submissions_count) }}
                                        </a>
                                    @endif
                                    @if ($copyAssistantEnabled && ! ($briefComplete[$site->id] ?? false))
                                        <a href="{{ route('sites.brief.edit', $site) }}"
                                           class="inline-flex min-h-[44px] items-center rounded-full border border-amber-300 bg-amber-50 px-3 py-1 font-medium text-amber-800 hover:bg-amber-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Copy needed</a>
                                    @endif
                                    <span class="text-gray-500">Edited <time datetime="{{ $site->updated_at->toIso8601String() }}">{{ $site->updated_at->diffForHumans() }}</time></span>
                                </div>

                                <div class="mt-auto flex flex-wrap gap-2 border-t border-gray-100 pt-4">
                                    <a href="{{ route('sites.editor', $site) }}"
                                       class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit</a>
                                    <a href="{{ route('sites.show', $site) }}"
                                       class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Settings</a>
                                </div>
                            </div>
                        </article>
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
