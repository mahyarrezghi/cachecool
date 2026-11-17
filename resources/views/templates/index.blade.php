<x-app-layout>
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

            @if ($templates->isEmpty())
                <div class="rounded-lg border border-dashed border-gray-300 bg-white p-12 text-center">
                    <h3 class="text-lg font-semibold text-gray-900">No templates installed</h3>
                    <p class="mx-auto mt-2 max-w-lg text-sm text-gray-500">
                        Add a folder such as <code class="rounded bg-gray-100 px-1">templates/agency/</code> containing
                        <code class="rounded bg-gray-100 px-1">index.html</code>, <code class="rounded bg-gray-100 px-1">about.html</code>
                        and an <code class="rounded bg-gray-100 px-1">assets/</code> folder, then refresh.
                    </p>
                </div>
            @else
                <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($templates as $template)
                        @php($isDisabled = in_array($template['slug'], $disabled ?? [], true))
                        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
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
                                        <p class="mt-1 text-xs text-gray-500">{{ count($template['pages']) }} {{ \Illuminate\Support\Str::plural('page', count($template['pages'])) }}</p>
                                    </div>
                                    @unless ($isDisabled)
                                        <a href="{{ route('sites.create', ['template' => $template['slug']]) }}"
                                           class="inline-flex min-h-[36px] items-center rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Use</a>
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
                                            class="inline-flex min-h-[36px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                        {{ $isDisabled ? 'Enable for new sites' : 'Disable for new sites' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
