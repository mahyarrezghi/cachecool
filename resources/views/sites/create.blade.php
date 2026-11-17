<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">New website</h2>
            <p class="mt-1 text-sm text-gray-500">Choose a template, give your site a name and a subdomain.</p>
        </div>
    </x-slot>

    @php
        $templateData = collect($templates)->map(fn ($template) => [
            'slug' => $template['slug'],
            'name' => $template['name'],
            'description' => $template['description'],
            'pages' => count($template['pages']),
            'preview' => route('templates.preview', ['template' => $template['slug'], 'file' => $template['pages'][0]['file']]),
        ])->values();
        $requested = old('template', request('template', $templateData->first()['slug'] ?? ''));
        $preselected = $templateData->pluck('slug')->contains($requested) ? $requested : ($templateData->first()['slug'] ?? '');
    @endphp

    <div class="py-10" x-data="createSite({
        templates: @js($templateData),
        baseDomain: @js(\App\Models\Site::baseDomain()),
        initialTemplate: @js($preselected),
        initialName: @js(old('name', '')),
    })">
        <form method="POST" action="{{ route('sites.store') }}" class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @csrf

            <x-auth-session-status :status="session('status')" />

            @if ($errors->has('plan'))
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first('plan') }}
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-5">
                <div class="lg:col-span-3">
                    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-100 px-5 py-4">
                            <h3 class="font-semibold text-gray-900">Template</h3>
                        </div>

                        @if ($templates->isEmpty())
                            <div class="px-5 py-10 text-center text-sm text-gray-500">
                                No templates found. Add a folder with HTML files to <code class="rounded bg-gray-100 px-1">templates/</code>.
                            </div>
                        @else
                            <div class="grid gap-3 p-4 sm:grid-cols-2">
                                @foreach ($templates as $template)
                                    <label class="cursor-pointer rounded-lg border p-4 transition focus-within:ring-2 focus-within:ring-brand-500 focus-within:ring-offset-2"
                                           :class="template === '{{ $template['slug'] }}' ? 'border-brand-500 ring-1 ring-brand-500 bg-brand-50/40' : 'border-gray-200 hover:border-gray-300'">
                                        <input type="radio" name="template" value="{{ $template['slug'] }}" class="sr-only"
                                               x-model="template" @change="loadPreview()">
                                        @if ($template['thumbnail'])
                                            <div class="-mx-4 -mt-4 mb-3 overflow-hidden rounded-t-lg border-b border-gray-200 bg-gray-100">
                                                <img src="{{ $template['thumbnail'] }}" alt="" loading="lazy"
                                                     class="h-32 w-full object-cover object-top">
                                            </div>
                                        @endif
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <span class="block font-semibold text-gray-900">{{ $template['name'] }}</span>
                                                <span class="mt-1 block text-xs text-gray-600">
                                                    {{ count($template['pages']) }} {{ \Illuminate\Support\Str::plural('page', count($template['pages'])) }}
                                                </span>
                                            </div>
                                            <span x-show="template === '{{ $template['slug'] }}'"
                                                  class="rounded-full bg-brand-600 px-2 py-0.5 text-xs font-medium text-white">Selected</span>
                                        </div>
                                        @if ($template['description'])
                                            <p class="mt-2 line-clamp-2 text-sm text-gray-500">{{ $template['description'] }}</p>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-100 px-5 py-4">
                            <h3 class="font-semibold text-gray-900">Details</h3>
                        </div>
                        <div class="space-y-5 px-5 py-5">
                            <div>
                                <x-input-label for="name" value="Website name" />
                                <x-text-input id="name" name="name" type="text" class="mt-1 block w-full"
                                              :value="old('name')" required x-model="name" @input="syncSlug()" />
                                <x-input-error :messages="$errors->get('name')" class="mt-2" />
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

                            <x-input-error :messages="$errors->get('template')" class="mt-2" />

                            <div class="pt-2">
                                <x-primary-button>
                                    Create website
                                </x-primary-button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                    <div class="flex items-center gap-3">
                        <h3 class="text-sm font-semibold text-gray-900">Preview</h3>
                        <span class="text-xs text-gray-500" x-text="templateName"></span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a :href="previewUrl" target="_blank" rel="noopener"
                           class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Open in new tab
                        </a>
                        <div class="flex rounded-md bg-gray-100 p-1 text-xs">
                            <button type="button" @click="device = 'desktop'" :aria-pressed="device === 'desktop'"
                                    class="min-h-[32px] rounded px-2.5 py-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                    :class="device === 'desktop' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Desktop</button>
                            <button type="button" @click="device = 'mobile'" :aria-pressed="device === 'mobile'"
                                    class="min-h-[32px] rounded px-2.5 py-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                    :class="device === 'mobile' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Mobile</button>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-100 p-4">
                    <div class="mx-auto w-full transition-[max-width] duration-200 motion-reduce:transition-none" :style="device === 'mobile' ? 'max-width:390px' : 'max-width:100%'">
                        <iframe x-ref="preview" :src="previewUrl" @load="onPreviewLoad()"
                                class="h-[640px] w-full rounded-lg border border-gray-300 bg-white shadow-sm"
                                title="Template preview"></iframe>
                    </div>
                </div>
                <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">
                    Scroll inside the preview to explore. Links and forms are disabled while previewing.
                </p>
            </div>
        </form>
    </div>

    <script>
        function createSite(config) {
            return {
                templates: config.templates,
                template: config.initialTemplate || (config.templates[0]?.slug ?? ''),
                baseDomain: config.baseDomain,
                name: config.initialName || '',
                slug: @js(old('slug', '')),
                slugTouched: @js((bool) old('slug')),
                device: 'desktop',
                previewUrl: '',

                get templateName() {
                    return this.templates.find(t => t.slug === this.template)?.name ?? '';
                },

                init() {
                    this.loadPreview();
                },

                loadPreview() {
                    const template = this.templates.find(t => t.slug === this.template);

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
