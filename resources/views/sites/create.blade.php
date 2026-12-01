<x-app-layout>
    <x-slot name="title">New website</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">New website</h2>
            <p class="mt-1 text-sm text-gray-500">Pick a template, preview it, then give your site a name and a subdomain.</p>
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

        $fallback = $suggestedCategory
            ? ($templateData->firstWhere('category', $suggestedCategory)['slug'] ?? null)
            : null;

        $requested = old('template', request('template', $fallback ?? $templateData->first()['slug'] ?? ''));
        $preselected = $templateData->pluck('slug')->contains($requested) ? $requested : ($templateData->first()['slug'] ?? '');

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
            ->sortBy(function ($items, $category) use ($categoryOrder, $suggestedCategory) {
                if ($suggestedCategory !== null && $category === $suggestedCategory) {
                    return -1;
                }

                $position = array_search($category, $categoryOrder, true);

                return $position === false ? PHP_INT_MAX : $position;
            });
    @endphp

    <div class="py-10" x-data="createSite({
        templates: @js($templateData),
        baseDomain: @js(\App\Models\Site::baseDomain()),
        initialTemplate: @js($preselected),
        initialName: @js(old('name', '')),
    })">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->has('plan'))
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first('plan') }}
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start">
                <aside class="lg:sticky lg:top-6">
                    @if ($suggestionEnabled)
                        <div class="mb-4 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                            <form method="POST" action="{{ route('sites.templates.suggest') }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label for="template-description" class="block text-sm font-semibold text-gray-900">Not sure which template?</label>
                                    <p class="mt-1 text-xs text-gray-500">Describe the business in a sentence and we will put the closest category first.</p>
                                    <textarea id="template-description" name="description" rows="3" maxlength="500" required
                                              class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                                              placeholder="A cleaning company in Leeds with a small team.">{{ old('description') }}</textarea>
                                    <x-input-error :messages="$errors->get('description')" class="mt-2" />
                                </div>
                                <x-secondary-button type="submit">Suggest a template</x-secondary-button>
                            </form>

                            @if ($suggestedCategory)
                                <p class="mt-3 border-t border-gray-100 pt-3 text-sm text-gray-600">
                                    Best fit: <span class="font-semibold text-gray-900">{{ $suggestedCategory }}</span>. Those templates are shown first.
                                </p>
                            @endif
                        </div>
                    @endif

                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                            <h3 class="font-semibold text-gray-900">Templates</h3>
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">{{ $templates->count() }}</span>
                        </div>

                        @if ($templates->isEmpty())
                            <div class="px-5 py-10 text-center text-sm text-gray-500">
                                No templates found. Add a folder with HTML files to <code class="rounded bg-gray-100 px-1">templates/</code>.
                            </div>
                        @else
                            <div class="relative max-h-80 overflow-y-auto p-3 lg:max-h-[calc(100vh-13rem)]">
                                @foreach ($groupedTemplates as $category => $items)
                                    <div class="mb-3 last:mb-0">
                                        <p class="sticky top-0 z-10 -mx-3 bg-white/95 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 backdrop-blur">
                                            {{ $category }}
                                            @if ($suggestedCategory === $category)
                                                <span class="ml-1 rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold normal-case tracking-normal text-brand-700">Suggested</span>
                                            @endif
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
                        @endif
                    </div>
                </aside>

                <section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                        <div class="min-w-0">
                            <h3 class="truncate font-semibold text-gray-900" x-text="templateName || 'Template preview'"></h3>
                            <p class="truncate text-xs text-gray-500" x-text="templateCategory"></p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <a :href="previewUrl" target="_blank" rel="noopener"
                               class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                Open in new tab
                            </a>

                            <div class="flex rounded-md bg-gray-100 p-1 text-xs">
                                <button type="button" @click="device = 'desktop'; fitPreview(false)" :aria-pressed="device === 'desktop'"
                                        class="min-h-[32px] rounded px-2.5 py-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                        :class="device === 'desktop' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Desktop</button>
                                <button type="button" @click="device = 'mobile'; fitPreview(true)" :aria-pressed="device === 'mobile'"
                                        class="min-h-[32px] rounded px-2.5 py-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                        :class="device === 'mobile' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Mobile</button>
                            </div>

                            <button type="button" @click="$dispatch('open-modal', 'create-site')"
                                    :disabled="!template"
                                    class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                                Create website
                            </button>
                        </div>
                    </div>

                    <div class="bg-gray-100 p-4">
                        <div x-ref="previewArea" class="h-[65vh] min-h-[420px] w-full overflow-hidden">
                            <div class="mx-auto h-full transition-[max-width] duration-200 motion-reduce:transition-none"
                                 :style="previewShellStyle(device === 'mobile')">
                                <iframe x-ref="preview" :src="previewUrl" @load="onPreviewLoad()"
                                        class="block rounded-lg border border-gray-300 bg-white shadow-sm"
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
        </div>

        <x-modal name="create-site" :show="$errors->hasAny(['name', 'description', 'slug', 'contact_email', 'template'])"
                 maxWidth="lg" focusable title="Create website">
            <form method="POST" action="{{ route('sites.store') }}" class="p-6">
                @csrf
                <input type="hidden" name="template" :value="template">

                <div class="flex items-center gap-3">
                    <template x-if="templateThumbnail">
                        <img :src="templateThumbnail" alt=""
                             class="h-12 w-16 shrink-0 rounded border border-gray-200 object-cover object-top">
                    </template>
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Create website</h2>
                        <p class="truncate text-sm text-gray-500">
                            <span x-text="templateName"></span>
                            <span x-show="templatePages">·</span>
                            <span x-text="templatePages"></span>
                        </p>
                    </div>
                </div>

                <div class="mt-5 space-y-5">
                    <div>
                        <x-input-label for="name" value="Website name" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full"
                                      :value="old('name')" required x-model="name" @input="syncSlug()" />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="description" value="One-line description (optional)" />
                        <x-text-input id="description" name="description" type="text" class="mt-1 block w-full" maxlength="160"
                                      :value="old('description')" placeholder="Shown after the page title in browser tabs" />
                        <p class="mt-1 text-xs text-gray-500">Shown after the page title and used as the default meta description, for example “Home — Your tagline”.</p>
                        <x-input-error :messages="$errors->get('description')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="slug" value="Subdomain" />
                        <div class="mt-1 flex rounded-md shadow-sm">
                            <x-text-input id="slug" name="slug" type="text" class="block w-full rounded-r-none"
                                          :value="old('slug')" x-model="slug" @input="slugTouched = true" />
                            <span class="inline-flex items-center rounded-r-md border border-l-0 border-gray-300 bg-gray-50 px-3 text-sm text-gray-500"
                                  x-text="'.' + baseDomain"></span>
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Lowercase letters, numbers and dashes.</p>
                        <x-input-error :messages="$errors->get('slug')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="contact_email" value="Contact form recipient (optional)" />
                        <x-text-input id="contact_email" name="contact_email" type="email" class="mt-1 block w-full"
                                      :value="old('contact_email')" placeholder="hello@yourcompany.com" />
                        <p class="mt-1 text-xs text-gray-500">Form submissions are emailed here. Defaults to your account email.</p>
                        <x-input-error :messages="$errors->get('contact_email')" class="mt-2" />
                    </div>

                    <x-input-error :messages="$errors->get('template')" />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Cancel</x-secondary-button>
                    <x-primary-button>Create website</x-primary-button>
                </div>
            </form>
        </x-modal>
    </div>

    <script>
        function createSite(config) {
            return {
                ...devicePreview(),
                templates: config.templates,
                template: config.initialTemplate || (config.templates[0]?.slug ?? ''),
                baseDomain: config.baseDomain,
                name: config.initialName || '',
                slug: @js(old('slug', '')),
                slugTouched: @js((bool) old('slug')),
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

                syncSlug() {
                    if (this.slugTouched) return;
                    this.slug = this.name
                        .toLowerCase()
                        .replace(/[^a-z0-9]+/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .slice(0, 63);
                },
            };
        }
    </script>
</x-app-layout>
