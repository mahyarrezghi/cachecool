<x-app-layout>
    <x-slot name="title">Change template</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('sites.show', $site) }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; {{ $site->name }}</a>
            <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">Change template</h2>
            <p class="mt-1 text-sm text-gray-500">Pick a new template and preview it before switching.</p>
        </div>
    </x-slot>

    @php
        $templateData = collect($templates)->map(fn ($template) => [
            'slug' => $template['slug'],
            'name' => $template['name'],
            'description' => $template['description'],
            'category' => $template['category'] ?? 'Other',
            'pages' => count($template['pages']),
            'thumbnail' => $template['thumbnail'],
            'preview' => route('templates.preview', ['template' => $template['slug'], 'file' => $template['pages'][0]['file']]),
        ])->values();

        $preselected = $templateData->pluck('slug')->contains(old('template'))
            ? old('template')
            : ($templateData->first()['slug'] ?? '');

        $categoryOrder = [
            'Agency & Studio',
            'Consulting & Corporate',
            'Professional Services',
            'SaaS & Apps',
            'Local Services',
            'Retail & Shops',
            'Real Estate & Property',
            'Travel & Stays',
            'Health & Wellness',
            'Education & Coaching',
            'Fitness & Sport',
            'Food & Drink',
            'Personal & Portfolio',
            'Landing Pages & Events',
        ];

        $groupedTemplates = $templateData
            ->groupBy('category')
            ->sortBy(fn ($items, $category) => array_search($category, $categoryOrder, true) === false
                ? PHP_INT_MAX
                : array_search($category, $categoryOrder, true));
    @endphp

    <div class="py-10" x-data="changeTemplate({
        templates: @js($templateData),
        initialTemplate: @js($preselected),
    })">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->has('template'))
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first('template') }}
                </div>
            @endif

            <div role="alert" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <p class="font-semibold">Changing the template resets your website content.</p>
                <p class="mt-1">All pages, custom content and per-page SEO settings are deleted and rebuilt from the new template. Your website name, subdomain, custom domain, favicon and form submissions are kept. This cannot be undone.</p>
            </div>

            @if ($templateData->isEmpty())
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-10 text-center shadow-xs">
                    <p class="text-sm text-gray-600">
                        There are no other templates available. This website is using
                        <span class="font-medium text-gray-900">{{ $current['name'] ?? $site->template_slug }}</span>.
                    </p>
                </div>
            @else
                <div class="grid gap-6 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start">
                    <aside class="lg:sticky lg:top-6">
                        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                                <h3 class="font-semibold text-gray-900">Templates</h3>
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">{{ $templateData->count() }}</span>
                            </div>

                            <div class="relative max-h-80 overflow-y-auto p-3 lg:max-h-[calc(100vh-13rem)]">
                                @foreach ($groupedTemplates as $category => $items)
                                    <div class="mb-3 last:mb-0">
                                        <p class="sticky top-0 z-10 -mx-3 bg-white/95 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 backdrop-blur">
                                            {{ $category }}
                                        </p>

                                        <div class="space-y-1">
                                            @foreach ($items as $template)
                                                <label class="flex cursor-pointer items-center gap-3 rounded-lg border p-2 transition focus-within:ring-2 focus-within:ring-brand-500 focus-within:ring-offset-2"
                                                       :class="template === '{{ $template['slug'] }}' ? 'border-brand-500 bg-brand-50/60 ring-1 ring-brand-500' : 'border-transparent hover:bg-gray-50'">
                                                    <input type="radio" name="template" value="{{ $template['slug'] }}" class="sr-only"
                                                           x-model="template" @change="loadPreview()">

                                                    @if ($template['thumbnail'])
                                                        <img src="{{ $template['thumbnail'] }}" alt="" loading="lazy"
                                                             class="h-10 w-14 shrink-0 rounded border border-gray-200 object-cover object-top">
                                                    @else
                                                        <span class="flex h-10 w-14 shrink-0 items-center justify-center rounded border border-gray-200 bg-gray-100 text-xs font-semibold text-gray-400">
                                                            {{ \Illuminate\Support\Str::upper(substr($template['name'], 0, 2)) }}
                                                        </span>
                                                    @endif

                                                    <span class="min-w-0 flex-1">
                                                        <span class="block truncate text-sm font-medium text-gray-900">{{ $template['name'] }}</span>
                                                        <span class="block text-xs text-gray-500">
                                                            {{ $template['pages'] }} {{ \Illuminate\Support\Str::plural('page', $template['pages']) }}
                                                        </span>
                                                    </span>

                                                    <svg x-show="template === '{{ $template['slug'] }}'" x-cloak
                                                         class="h-4 w-4 shrink-0 text-brand-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M16.704 5.293a1 1 0 010 1.414l-7.5 7.5a1 1 0 01-1.414 0l-3.5-3.5a1 1 0 111.414-1.414L8.5 12.086l6.793-6.793a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                                    </svg>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </aside>

                    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                            <div class="min-w-0">
                                <h3 class="truncate font-semibold text-gray-900" x-text="templateName || 'Template preview'"></h3>
                                <p class="truncate text-xs text-gray-500" x-text="templateCategory"></p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <a :href="previewUrl" target="_blank" rel="noopener"
                                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                    Open in new tab
                                </a>

                                <div class="flex rounded-md bg-gray-100 p-1 text-xs">
                                    <button type="button" @click="device = 'desktop'; fitPreview(false)" :aria-pressed="device === 'desktop'"
                                            class="min-h-[32px] rounded px-2.5 py-1 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                            :class="device === 'desktop' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">Desktop</button>
                                    <button type="button" @click="device = 'mobile'; fitPreview(true)" :aria-pressed="device === 'mobile'"
                                            class="min-h-[32px] rounded px-2.5 py-1 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                            :class="device === 'mobile' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">Mobile</button>
                                </div>

                                <button type="button" @click="$dispatch('open-modal', 'change-template')"
                                        :disabled="!template"
                                        class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white shadow-xs hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                                    Change template
                                </button>
                            </div>
                        </div>

                        <div class="bg-gray-100 p-4">
                            <div x-ref="previewArea" class="h-[65vh] min-h-[420px] w-full overflow-hidden">
                                <div class="mx-auto h-full transition-[max-width] duration-200 motion-reduce:transition-none"
                                     :style="previewShellStyle(device === 'mobile')">
                                    <iframe x-ref="preview" :src="previewUrl" @load="onPreviewLoad()"
                                            class="block rounded-lg border border-gray-300 bg-white shadow-xs"
                                            :style="previewFrameStyle(device === 'mobile')"
                                            title="Template preview"></iframe>
                                </div>
                            </div>
                        </div>

                        <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">
                            Scroll inside the preview to explore. Links and forms are disabled while previewing.
                        </p>
                    </section>
                </div>
            @endif
        </div>

        <x-modal name="change-template" :show="$errors->hasAny(['template', '_cc_reset'])"
                 maxWidth="lg" focusable title="Change template">
            <form method="POST" action="{{ route('sites.template.update', $site) }}" class="p-6">
                @csrf
                <input type="hidden" name="template" :value="template">
                <input type="hidden" name="_cc_reset" value="1">

                <div class="flex items-center gap-3">
                    <template x-if="templateThumbnail">
                        <img :src="templateThumbnail" alt=""
                             class="h-12 w-16 shrink-0 rounded border border-gray-200 object-cover object-top">
                    </template>
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Change template</h2>
                        <p class="truncate text-sm text-gray-500">
                            <span x-text="templateName"></span>
                            <span x-show="templatePages">·</span>
                            <span x-text="templatePages"></span>
                        </p>
                    </div>
                </div>

                <div role="alert" class="mt-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    All existing pages, custom content and per-page SEO settings will be deleted. This cannot be undone.
                </div>

                <x-input-error :messages="$errors->get('_cc_reset')" class="mt-3" />

                <div class="mt-6 flex justify-end gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Cancel</x-secondary-button>
                    <x-danger-button>Change template</x-danger-button>
                </div>
            </form>
        </x-modal>
    </div>

    <script>
        function changeTemplate(config) {
            return {
                ...devicePreview(),
                templates: config.templates,
                template: config.initialTemplate || (config.templates[0]?.slug ?? ''),
                device: 'desktop',
                previewUrl: '',

                get selectedTemplate() {
                    return this.templates.find(t => t.slug === this.template) ?? null;
                },

                get templateName() {
                    return this.selectedTemplate?.name ?? '';
                },

                get templateCategory() {
                    return this.selectedTemplate?.category ?? '';
                },

                get templateThumbnail() {
                    return this.selectedTemplate?.thumbnail ?? null;
                },

                get templatePages() {
                    const pages = this.selectedTemplate?.pages ?? 0;

                    return `${pages} ${pages === 1 ? 'page' : 'pages'}`;
                },

                init() {
                    this.loadPreview();
                    this.mountPreview(() => this.device === 'mobile');
                },

                loadPreview() {
                    const template = this.selectedTemplate;

                    if (template) {
                        this.previewUrl = template.preview;
                    }
                },

                onPreviewLoad() {
                    const frame = this.$refs.preview;

                    try {
                        const doc = frame.contentDocument;

                        doc.addEventListener('click', (event) => {
                            if (event.target.closest('a')) event.preventDefault();
                        }, true);

                        doc.addEventListener('submit', (event) => event.preventDefault(), true);
                    } catch (error) {
                        // Preview is same-origin; if that ever changes, keep the iframe usable.
                    }
                },
            };
        }
    </script>
</x-app-layout>
