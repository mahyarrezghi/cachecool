@php
    $hasFilters = $search !== '' || $status !== '' || $category !== '';
    $filterQuery = array_filter([
        'q' => $search,
        'status' => $status,
        'category' => $category,
        'view' => $view,
    ], fn ($value) => $value !== '');
@endphp

<x-app-layout>
    <x-slot name="title">Templates</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-gray-800">Templates</h2>
                    <p class="mt-1 text-sm text-gray-500">Templates come from the <code class="rounded bg-gray-100 px-1">templates/</code> folder. Drop in a folder of HTML files and refresh this list.</p>
                </div>
                <form method="POST" action="{{ route('admin.templates.refresh') }}">
                    @csrf
                    <x-secondary-button type="submit">Refresh templates</x-secondary-button>
                </form>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <div class="flex flex-wrap items-end justify-between gap-3">
                <form method="GET" class="flex flex-wrap items-end gap-2">
                    <input type="hidden" name="view" value="{{ $view }}">

                    <div>
                        <label for="template-search" class="sr-only">Search templates</label>
                        <input id="template-search" name="q" type="search" value="{{ $search }}" placeholder="Search name, description or category"
                               class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                    </div>

                    <div>
                        <label for="template-status" class="sr-only">Status</label>
                        <select id="template-status" name="status"
                                class="min-h-[44px] rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <option value="">All statuses</option>
                            <option value="enabled" @selected($status === 'enabled')>Enabled</option>
                            <option value="disabled" @selected($status === 'disabled')>Disabled</option>
                        </select>
                    </div>

                    <div>
                        <label for="template-category" class="sr-only">Category</label>
                        <select id="template-category" name="category"
                                class="min-h-[44px] rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <option value="">All categories</option>
                            @foreach ($categories as $option)
                                <option value="{{ $option }}" @selected($category === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>

                    <x-secondary-button type="submit">Apply</x-secondary-button>

                    @if ($hasFilters)
                        <a href="{{ route('admin.templates.index', ['view' => $view]) }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                    @endif
                </form>

                <div class="inline-flex rounded-md border border-gray-300 bg-white p-0.5" role="group" aria-label="Template layout">
                    <a href="{{ route('admin.templates.index', array_merge($filterQuery, ['view' => 'grid'])) }}"
                       @if ($view === 'grid') aria-current="page" @endif
                       class="inline-flex min-h-[34px] items-center rounded px-3 py-1.5 text-sm font-medium focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $view === 'grid' ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                        Grid
                    </a>
                    <a href="{{ route('admin.templates.index', array_merge($filterQuery, ['view' => 'list'])) }}"
                       @if ($view === 'list') aria-current="page" @endif
                       class="inline-flex min-h-[34px] items-center rounded px-3 py-1.5 text-sm font-medium focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $view === 'list' ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                        List
                    </a>
                </div>
            </div>

            @if ($templates->total() === 0)
                <div class="rounded-lg border border-dashed border-gray-300 bg-white p-12 text-center">
                    @if ($hasFilters)
                        <h3 class="text-lg font-semibold text-gray-900">No templates match your filters</h3>
                        <p class="mx-auto mt-2 max-w-lg text-sm text-gray-500">Try a different search term, status or category.</p>
                        <a href="{{ route('admin.templates.index', ['view' => $view]) }}"
                           class="mt-4 inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Clear filters
                        </a>
                    @else
                        <h3 class="text-lg font-semibold text-gray-900">No templates installed</h3>
                        <p class="mx-auto mt-2 max-w-lg text-sm text-gray-500">
                            Add a folder such as <code class="rounded bg-gray-100 px-1">templates/agency/</code> containing
                            <code class="rounded bg-gray-100 px-1">index.html</code>, <code class="rounded bg-gray-100 px-1">about.html</code>
                            and an <code class="rounded bg-gray-100 px-1">assets/</code> folder, then refresh.
                        </p>
                    @endif
                </div>
            @elseif ($view === 'list')
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th scope="col" class="px-5 py-3 font-medium">Template</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Category</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Pages</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                    <th scope="col" class="px-5 py-3 text-right font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($templates as $template)
                                    @php($isDisabled = in_array($template['slug'], $disabled ?? [], true))
                                    <tr>
                                        <td class="px-5 py-3">
                                            <div class="flex items-center gap-3">
                                                <div class="h-10 w-16 shrink-0 overflow-hidden rounded border border-gray-100 bg-gray-100">
                                                    @if ($template['thumbnail'])
                                                        <img src="{{ $template['thumbnail'] }}" alt="{{ $template['name'] }} screenshot"
                                                             loading="lazy" class="h-full w-full object-cover object-top">
                                                    @else
                                                        <span class="flex h-full w-full items-center justify-center text-xs font-semibold uppercase text-gray-400">{{ mb_substr($template['name'], 0, 1) }}</span>
                                                    @endif
                                                </div>
                                                <div>
                                                    <p class="font-medium text-gray-900">{{ $template['name'] }}</p>
                                                    @if ($template['description'])
                                                        <p class="mt-0.5 max-w-md text-xs text-gray-500">{{ $template['description'] }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $template['category'] }}</td>
                                        <td class="px-5 py-3 text-gray-700">{{ count($template['pages']) }}</td>
                                        <td class="px-5 py-3">
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $isDisabled ? 'bg-gray-100 text-gray-600' : 'bg-green-50 text-green-700' }}">
                                                {{ $isDisabled ? 'Disabled' : 'Enabled' }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3">
                                            <div class="flex flex-wrap items-center justify-end gap-2">
                                                <a href="{{ route('templates.preview', ['template' => $template['slug'], 'file' => $template['pages'][0]['file']]) }}"
                                                   target="_blank" rel="noopener"
                                                   class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                                    Preview
                                                </a>
                                                @unless ($isDisabled)
                                                    <a href="{{ route('sites.create', ['template' => $template['slug']]) }}"
                                                       class="inline-flex min-h-[32px] items-center rounded-md bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                                        Use
                                                    </a>
                                                @endunless
                                                <form method="POST" action="{{ route('admin.templates.toggle', ['template' => $template['slug']]) }}">
                                                    @csrf
                                                    <button type="submit"
                                                            class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                                        {{ $isDisabled ? 'Enable' : 'Disable' }}
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($templates as $template)
                        @php($isDisabled = in_array($template['slug'], $disabled ?? [], true))
                        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="h-52 border-b border-gray-100 bg-gray-100">
                                @if ($template['thumbnail'])
                                    <img src="{{ $template['thumbnail'] }}" alt="{{ $template['name'] }} screenshot"
                                         loading="lazy"
                                         class="h-full w-full object-cover object-top">
                                @else
                                    <iframe src="{{ route('templates.preview', ['template' => $template['slug'], 'file' => $template['pages'][0]['file']]) }}"
                                            loading="lazy" title="{{ $template['name'] }} preview"
                                            class="pointer-events-none h-full w-full border-0"></iframe>
                                @endif
                            </div>
                            <div class="space-y-3 px-5 py-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h3 class="flex items-center gap-2 font-semibold text-gray-900">
                                            {{ $template['name'] }}
                                            @if ($isDisabled)
                                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Disabled</span>
                                            @endif
                                        </h3>
                                        <p class="mt-1 text-xs text-gray-500">{{ $template['category'] }} &middot; {{ count($template['pages']) }} {{ \Illuminate\Support\Str::plural('page', count($template['pages'])) }}</p>
                                    </div>
                                    @unless ($isDisabled)
                                        <a href="{{ route('sites.create', ['template' => $template['slug']]) }}"
                                           class="inline-flex min-h-[44px] items-center rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Use</a>
                                    @endunless
                                </div>
                                @if ($template['description'])
                                    <p class="text-sm text-gray-500">{{ $template['description'] }}</p>
                                @endif
                                <div class="flex flex-wrap gap-2 text-xs text-gray-500">
                                    @foreach (array_slice($template['pages'], 0, 6) as $page)
                                        <a href="{{ route('templates.preview', ['template' => $template['slug'], 'file' => $page['file']]) }}"
                                           target="_blank" rel="noopener"
                                           class="rounded-full border border-gray-200 px-2 py-0.5 hover:bg-gray-50">
                                            {{ $page['title'] }}
                                        </a>
                                    @endforeach
                                </div>
                                <form method="POST" action="{{ route('admin.templates.toggle', ['template' => $template['slug']]) }}">
                                    @csrf
                                    <button type="submit"
                                            class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                        {{ $isDisabled ? 'Enable for new sites' : 'Disable for new sites' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            {{ $templates->links() }}
        </div>
    </div>
</x-app-layout>
