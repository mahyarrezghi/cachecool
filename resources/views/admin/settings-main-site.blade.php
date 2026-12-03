@php($current = $mainSite ? ($templates[$mainSite->template_slug] ?? null) : null)

<div class="rounded-lg border border-gray-200 bg-white shadow-xs">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Main site</h3>
        <p class="mt-1 text-sm text-gray-500">
            Render a template on the app root. You can edit its pages from the site editor, just like a customer website.
            Existing app routes such as <code class="rounded bg-gray-100 px-1">/pricing</code>, <code class="rounded bg-gray-100 px-1">/dashboard</code>
            and <code class="rounded bg-gray-100 px-1">/login</code> keep priority over template pages.
        </p>
    </div>

    @if ($mainSite)
        <div class="border-b border-gray-100 px-5 py-5">
            <div class="flex flex-wrap items-start gap-4">
                @if (! empty($current['thumbnail']))
                    <img src="{{ $current['thumbnail'] }}" alt="" class="h-16 w-24 shrink-0 rounded-md border border-gray-200 object-cover object-top">
                @else
                    <span class="flex h-16 w-24 shrink-0 items-center justify-center rounded-md border border-gray-200 bg-gray-100 text-sm font-semibold text-gray-400">
                        {{ \Illuminate\Support\Str::upper(substr($current['name'] ?? $mainSite->template_slug, 0, 2)) }}
                    </span>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold text-gray-900">{{ $current['name'] ?? $mainSite->template_slug }}</p>
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $mainSiteEnabled ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                            {{ $mainSiteEnabled ? 'Live at /' : 'Disabled' }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ $mainSite->name }} &middot;
                        {{ $mainSite->pages()->count() }} {{ \Illuminate\Support\Str::plural('page', $mainSite->pages()->count()) }}
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ route('sites.editor', $mainSite) }}"
                           class="inline-flex min-h-[44px] items-center rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Edit content
                        </a>
                        <a href="{{ route('sites.show', $mainSite) }}"
                           class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Site settings
                        </a>
                        @if ($mainSiteEnabled)
                            <a href="{{ route('home') }}" target="_blank" rel="noopener"
                               class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                Open
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.settings.main-site.update') }}" class="space-y-5 px-5 py-5">
        @csrf
        @method('PATCH')

        <div>
            <x-input-label for="main_site_template" value="Template" />
            <select id="main_site_template" name="template"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                <option value="">None (disabled)</option>
                @foreach ($templates as $template)
                    <option value="{{ $template['slug'] }}" @selected(old('template', $mainSite?->template_slug) === $template['slug'])>
                        {{ $template['name'] }} ({{ count($template['pages']) }} {{ \Illuminate\Support\Str::plural('page', count($template['pages'])) }})
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500">
                Templates disabled for new customer sites can still be used here.
            </p>
            <x-input-error :messages="$errors->get('template')" class="mt-2" />
        </div>

        @if ($mainSite)
            <label class="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <input type="checkbox" name="_cc_reset" value="1"
                       class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                <span>Replace the current template and reset its pages, content and per-page SEO. Leave unchecked to keep the current content.</span>
            </label>
            <x-input-error :messages="$errors->get('_cc_reset')" class="mt-2" />
        @endif

        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>Save main site</x-primary-button>
            <p class="text-xs text-gray-500">Choosing None stops serving the main site but keeps its content.</p>
        </div>
    </form>
</div>
