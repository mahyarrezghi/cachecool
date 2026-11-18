@extends('layouts.editor')

@section('body')
    @php
        $editorConfig = [
            'sections' => $sections,
            'values' => $values,
            'sharedKeys' => $sharedKeys,
            'colors' => $colors,
            'previewUrl' => $previewUrl,
            'saveUrl' => route('sites.pages.save', [$site, $page]),
            'uploadUrl' => route('sites.assets.store', $site),
            'csrf' => csrf_token(),
            'seo' => (object) $seo,
            'maxUploadMb' => max(1, (int) round(config('sites.max_upload_kb') / 1024)),
        ];
        $pages = $site->pages->map(fn ($p) => [
            'id' => $p->id,
            'title' => $p->title,
            'path' => $p->path,
            'url' => route('sites.editor', [$site, $p]),
            'active' => $p->id === $page->id,
        ])->values();
    @endphp

    <div class="flex h-screen flex-col" x-data="siteEditor(@js($editorConfig))" x-init="init()">
        <header class="flex shrink-0 flex-wrap items-center gap-3 border-b border-gray-200 bg-white px-4 py-3">
            <a href="{{ route('sites.index') }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; Websites</a>
            <div class="h-6 w-px bg-gray-200"></div>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-gray-900">{{ $site->name }}</p>
                <p class="truncate text-xs text-gray-600">{{ $site->subdomainUrl() }}</p>
            </div>

            <nav class="flex flex-wrap items-center gap-1" aria-label="Pages">
                @foreach ($pages as $item)
                    <a href="{{ $item['url'] }}"
                       @if ($item['active']) aria-current="page" @endif
                       class="inline-flex min-h-[36px] items-center rounded-md px-2.5 py-1 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $item['active'] ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">
                        {{ $item['title'] }}
                    </a>
                @endforeach
            </nav>

            <div class="ml-auto flex flex-wrap items-center gap-3">
                <div class="flex rounded-md bg-gray-100 p-1 text-xs lg:hidden" role="group" aria-label="Editor panel">
                    <button type="button" @click="panel = 'fields'" :aria-pressed="panel === 'fields'"
                            class="rounded px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                            :class="panel === 'fields' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Fields</button>
                    <button type="button" @click="panel = 'preview'" :aria-pressed="panel === 'preview'"
                            class="rounded px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                            :class="panel === 'preview' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Preview</button>
                </div>
                <span class="text-xs text-gray-600" x-show="status" x-text="status" role="status" aria-live="polite"></span>
                <label class="flex items-center gap-2 text-xs text-gray-600" x-show="sharedKeys.length > 0" title="Update the same field on every page">
                    <input type="checkbox" x-model="shared" class="rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500">
                    Apply to all pages
                </label>
                <a href="{{ $site->subdomainUrl() }}" target="_blank" rel="noopener"
                   class="inline-flex min-h-[36px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">View site</a>
                <button type="button" @click="save()" :disabled="saving"
                        class="inline-flex min-h-[36px] items-center rounded-md bg-brand-600 px-4 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:opacity-50"
                        x-text="saving ? 'Saving…' : 'Save changes'"></button>
            </div>
        </header>

        @if (session('status') || $errors->any())
            <div class="shrink-0 space-y-2 px-4 pt-3">
                <x-auth-session-status :status="session('status')" />
                @if ($errors->any())
                    <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <ul class="list-inside list-disc space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        <div class="flex min-h-0 flex-1">
            <aside class="w-full max-w-md flex-col border-r border-gray-200 bg-white lg:flex lg:w-96"
                   :class="panel === 'fields' ? 'flex' : 'hidden'">
                <div class="shrink-0 space-y-3 border-b border-gray-100 px-4 py-3">
                    <div class="flex rounded-md bg-gray-100 p-1 text-sm">
                        <button type="button" @click="tab = 'content'" :aria-pressed="tab === 'content'"
                                class="flex-1 rounded px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="tab === 'content' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Content</button>
                        <button type="button" @click="tab = 'colors'" :aria-pressed="tab === 'colors'"
                                class="flex-1 rounded px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="tab === 'colors' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">Colors</button>
                        <button type="button" @click="tab = 'seo'" :aria-pressed="tab === 'seo'"
                                class="flex-1 rounded px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="tab === 'seo' ? 'bg-white font-medium text-gray-900 shadow-sm' : 'text-gray-600'">SEO</button>
                    </div>
                    <input id="editor-search" type="search" x-model="search" placeholder="Search fields…" aria-label="Search fields" x-show="tab === 'content'"
                           class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto [contain:paint]" x-show="tab === 'content'">
                    <template x-for="section in filteredSections" :key="section.key">
                        <details class="group border-b border-gray-100" open>
                            <summary class="flex cursor-pointer items-center justify-between px-4 py-3 text-sm font-semibold text-gray-900">
                                <span x-text="section.label"></span>
                                <span class="text-xs font-normal text-gray-600" x-text="section.fields.length + ' fields'"></span>
                            </summary>
                            <div class="space-y-4 px-4 pb-5">
                                <template x-for="field in section.fields" :key="field.key">
                                    <div :id="'field-' + field.key"
                                         class="-mx-2 rounded-md px-2 py-1 transition-colors duration-300 motion-reduce:transition-none"
                                         :class="activeField === field.key ? 'bg-brand-50 ring-1 ring-brand-500' : ''">
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="text-xs font-medium text-gray-700" x-text="field.label"></label>
                                            <span class="text-xs uppercase tracking-wide text-gray-600" x-text="field.type"></span>
                                        </div>

                                        <template x-if="field.type === 'text'">
                                            <div class="mt-1">
                                                <textarea x-show="field.long" :value="values[field.key]" rows="3"
                                                          :aria-label="field.label"
                                                          @input="setText(field.key, $event.target.value)"
                                                          class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"></textarea>
                                                <input x-show="!field.long" type="text" :value="values[field.key]"
                                                       :aria-label="field.label"
                                                       @input="setText(field.key, $event.target.value)"
                                                       class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                            </div>
                                        </template>

                                        <template x-if="field.type === 'link'">
                                            <div class="mt-1">
                                                <input type="text" :value="values[field.key]"
                                                       :aria-label="field.label"
                                                       @input="setLink(field.key, $event.target.value)"
                                                       placeholder="/about or https://example.com"
                                                       class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                            </div>
                                        </template>

                                        <template x-if="field.type === 'image'">
                                            <div class="mt-1 space-y-2">
                                                <div class="flex gap-3">
                                                    <div class="h-16 w-24 shrink-0 overflow-hidden rounded border border-gray-200 bg-gray-50">
                                                        <template x-if="values[field.key] && values[field.key].src">
                                                            <img :src="values[field.key].src" alt="" class="h-full w-full object-cover">
                                                        </template>
                                                    </div>
                                                    <div class="min-w-0 flex-1 space-y-2">
                                                        <input type="text" :value="values[field.key] ? values[field.key].src : ''"
                                                               :aria-label="'Image URL for ' + field.label"
                                                               @input="setImage(field.key, 'src', $event.target.value)"
                                                               class="block w-full rounded-md border-gray-300 text-xs shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                                        <div class="flex items-center gap-2">
                                                            <label class="cursor-pointer rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-within:ring-2 focus-within:ring-brand-500">
                                                                Upload image
                                                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only"
                                                                       @change="uploadImage($event, field.key)">
                                                            </label>
                                                            <span class="text-xs text-gray-600">jpg, png, webp, gif · max <span x-text="maxUploadMb"></span> MB</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <input type="text" placeholder="Alt text"
                                                       :aria-label="'Alt text for ' + field.label"
                                                       :value="values[field.key] ? values[field.key].alt : ''"
                                                       @input="setImage(field.key, 'alt', $event.target.value)"
                                                       class="block w-full rounded-md border-gray-300 text-xs shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </details>
                    </template>

                    <p class="px-4 py-6 text-sm text-gray-500" x-show="filteredSections.length === 0">
                        No editable fields matched.
                    </p>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 [contain:paint]" x-show="tab === 'colors'">
                    <p class="text-xs text-gray-600">These colors apply to every page of this website.</p>

                    <template x-for="color in colors" :key="color.key">
                        <div class="mt-4 flex items-center gap-3">
                            <input type="color" :value="colorValues[color.key]" @input="setColor(color.key, $event.target.value)"
                                   :aria-label="color.label"
                                   class="h-10 w-10 shrink-0 cursor-pointer rounded border border-gray-300 bg-white p-0.5">
                            <div class="min-w-0 flex-1">
                                <label class="block truncate text-xs font-medium text-gray-700" x-text="color.label"></label>
                                <input type="text" :value="colorValues[color.key]" @input="setColorFromText(color.key, $event.target.value)"
                                       @blur="$event.target.value = colorValues[color.key]" maxlength="7" spellcheck="false" :aria-label="color.label + ' hex value'"
                                       class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-sm focus:border-brand-500 focus:ring-brand-500">
                            </div>
                            <button type="button" @click="resetColor(color.key)" :disabled="colorValues[color.key] === color.default"
                                    class="min-h-[32px] shrink-0 rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-40">Reset</button>
                        </div>
                    </template>

                    <p class="py-6 text-sm text-gray-500" x-show="colors.length === 0">
                        This template has no editable colors.
                    </p>

                    <button type="button" @click="resetAllColors()" x-show="colors.length > 0"
                            class="mt-5 inline-flex min-h-[36px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                        Reset all colors
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 [contain:paint]" x-show="tab === 'seo'">
                    <form method="POST" action="{{ route('sites.pages.seo', [$site, $page]) }}" class="space-y-5">
                        @csrf
                        @method('PUT')

                        <div>
                            <label class="text-xs font-medium text-gray-700" for="seo-title">Meta title</label>
                            <input id="seo-title" name="title" type="text" x-model="seo.title" maxlength="255"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                            <p class="mt-1 text-right text-xs text-gray-600"><span x-text="(seo.title || '').length">0</span> / 255</p>
                        </div>

                        <div>
                            <label class="text-xs font-medium text-gray-700" for="seo-description">Meta description</label>
                            <textarea id="seo-description" name="description" rows="3" x-model="seo.description" maxlength="500"
                                      class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"></textarea>
                            <p class="mt-1 text-right text-xs text-gray-600"><span x-text="(seo.description || '').length">0</span> / 500</p>
                        </div>

                        <div>
                            <label class="text-xs font-medium text-gray-700" for="seo-og">Social share image</label>
                            <input id="seo-og" name="og_image" type="text" x-model="seo.og_image"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-xs shadow-sm focus:border-brand-500 focus:ring-brand-500">
                            <label class="mt-2 inline-flex cursor-pointer items-center rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-within:ring-2 focus-within:ring-brand-500">
                                Upload image
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only"
                                       @change="uploadOgImage($event)">
                            </label>
                            <p class="mt-1 text-xs text-gray-600">Recommended 1200 × 630 px. Max <span x-text="maxUploadMb"></span> MB.</p>
                        </div>

                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="noindex" value="1" x-model="seo.noindex"
                                   class="rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500">
                            Hide this page from search engines
                        </label>

                        <div>
                            <button type="submit" class="inline-flex min-h-[40px] items-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                Save SEO settings
                            </button>
                        </div>
                    </form>
                </div>
            </aside>

            <main class="min-w-0 flex-1 flex-col bg-gray-200 lg:flex"
                  :class="panel === 'preview' ? 'flex' : 'hidden'">
                <div class="flex shrink-0 items-center justify-between border-b border-gray-300 bg-gray-100 px-4 py-2">
                    <span class="text-xs text-gray-600">Live preview</span>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="mobile = false" :aria-pressed="! mobile"
                                class="min-h-[32px] rounded px-2 py-1 text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="!mobile ? 'bg-white font-medium shadow-sm' : 'text-gray-600'">Desktop</button>
                        <button type="button" @click="mobile = true" :aria-pressed="mobile"
                                class="min-h-[32px] rounded px-2 py-1 text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="mobile ? 'bg-white font-medium shadow-sm' : 'text-gray-600'">Mobile</button>
                        <button type="button" @click="refreshPreview()" class="min-h-[32px] rounded px-2 py-1 text-xs text-gray-600 hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Refresh</button>
                    </div>
                </div>
                <div class="min-h-0 flex-1 overflow-auto p-4">
                    <div class="mx-auto h-full transition-[max-width] duration-200 motion-reduce:transition-none" :style="mobile ? 'max-width:390px' : 'max-width:100%'">
                        <iframe x-ref="preview" :src="previewUrl" @load="onPreviewLoad()"
                                class="h-full w-full rounded-lg border border-gray-300 bg-white shadow-sm"
                                title="Site preview"></iframe>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function siteEditor(config) {
            return {
                tab: 'content',
                panel: 'fields',
                search: '',
                mobile: false,
                shared: false,
                dirty: false,
                saving: false,
                status: '',
                statusTimer: null,
                activeField: null,
                activeFieldTimer: null,
                sections: config.sections,
                values: config.values,
                sharedKeys: config.sharedKeys,
                colors: config.colors || [],
                colorValues: Object.fromEntries((config.colors || []).map(color => [color.key, color.value])),
                previewUrl: config.previewUrl,
                saveUrl: config.saveUrl,
                uploadUrl: config.uploadUrl,
                maxUploadMb: config.maxUploadMb || 5,
                csrf: config.csrf,
                seo: config.seo || {},

                get filteredSections() {
                    const query = this.search.trim().toLowerCase();

                    return this.sections
                        .map(section => ({
                            ...section,
                            fields: section.fields.filter(field => {
                                if (!query) return true;
                                const text = value => typeof value === 'string'
                                    ? value
                                    : (value && typeof value === 'object' ? Object.values(value).join(' ') : '');
                                const haystack = [field.label, section.label, field.type, field.default, this.values[field.key]]
                                    .map(text).join(' ').toLowerCase();
                                return haystack.includes(query);
                            }),
                        }))
                        .filter(section => section.fields.length > 0);
                },

                init() {
                    window.addEventListener('beforeunload', (event) => {
                        if (!this.dirty) return;
                        event.preventDefault();
                        event.returnValue = '';
                    });
                },

                setText(key, value) {
                    this.values[key] = value;
                    this.markDirty();
                    this.patch(key, 'text');
                },

                setLink(key, value) {
                    this.values[key] = value;
                    this.markDirty();
                    this.patch(key, 'link');
                },

                setImage(key, property, value) {
                    this.values[key] = { ...(this.values[key] || {}), [property]: value };
                    this.markDirty();
                    this.patch(key, 'image');
                },

                setColor(key, value) {
                    const color = String(value).toLowerCase();

                    if (!/^#[0-9a-f]{6}$/.test(color)) return;

                    this.colorValues[key] = color;
                    this.markDirty();
                    this.patchColors();
                },

                setColorFromText(key, value) {
                    if (/^#[0-9a-f]{6}$/i.test(value)) this.setColor(key, value);
                },

                resetColor(key) {
                    const color = this.colors.find(item => item.key === key);

                    if (color) this.setColor(key, color.default);
                },

                resetAllColors() {
                    this.colors.forEach(color => { this.colorValues[color.key] = color.default; });
                    this.markDirty();
                    this.patchColors();
                },

                patchColors() {
                    const frame = this.$refs.preview;
                    if (!frame) return;

                    let doc;
                    try {
                        doc = frame.contentDocument;
                    } catch (error) {
                        return;
                    }
                    if (!doc || !doc.head) return;

                    let style = doc.getElementById('cc-editor-colors');

                    if (!style) {
                        style = doc.createElement('style');
                        style.id = 'cc-editor-colors';
                        doc.head.appendChild(style);
                    }

                    const declarations = this.colors
                        .filter(color => this.colorValues[color.key])
                        .map(color => `${color.key}:${this.colorValues[color.key]};`)
                        .join('');

                    style.textContent = `:root{${declarations}}`;
                },

                markDirty() {
                    this.dirty = true;
                },

                onPreviewLoad() {
                    const frame = this.$refs.preview;

                    try {
                        const doc = frame.contentDocument;

                        doc.addEventListener('click', (event) => {
                            if (event.target.closest('a')) event.preventDefault();

                            const key = this.previewFieldKey(event.target);

                            if (key) this.highlightField(key);
                        }, true);

                    } catch (error) {
                        // Preview is same-origin; failures fall back to the refresh button.
                    }
                },

                previewFieldKey(target) {
                    for (let node = target; node && node.nodeType === 1; node = node.parentElement) {
                        if (node.dataset.ccLink) return node.dataset.ccLink;
                        if (node.dataset.ccImg) return node.dataset.ccImg;
                        if (node.dataset.ccImgAlt) return node.dataset.ccImgAlt;

                        for (const name of node.getAttributeNames()) {
                            if (name.startsWith('data-cc-t')) return node.getAttribute(name);
                        }
                    }

                    return null;
                },

                highlightField(key) {
                    if (!this.fieldByKey(key)) return;

                    this.tab = 'content';
                    this.panel = 'fields';

                    if (!this.filteredSections.some(section => section.fields.some(field => field.key === key))) {
                        this.search = '';
                    }

                    this.activeField = key;

                    this.$nextTick(() => {
                        const element = document.getElementById('field-' + key);
                        if (!element) return;

                        const details = element.closest('details');
                        if (details) details.open = true;

                        element.scrollIntoView({ block: 'center' });

                        const input = Array.from(element.querySelectorAll('input:not([type=file]):not([type=checkbox]), textarea'))
                            .find(node => node.offsetParent !== null);
                        if (input) input.focus({ preventScroll: true });
                    });

                    if (this.activeFieldTimer) clearTimeout(this.activeFieldTimer);
                    this.activeFieldTimer = setTimeout(() => { this.activeField = null; }, 2000);
                },

                refreshPreview() {
                    this.$refs.preview.src = this.previewUrl + (this.previewUrl.includes('?') ? '&' : '?') + 't=' + Date.now();
                },

                fieldByKey(key) {
                    for (const section of this.sections) {
                        for (const field of section.fields) {
                            if (field.key === key) return field;
                        }
                    }
                    return null;
                },

                patch(key, type) {
                    const frame = this.$refs.preview;
                    if (!frame) return;

                    let doc;
                    try {
                        doc = frame.contentDocument;
                    } catch (error) {
                        return;
                    }
                    if (!doc) return;

                    const value = this.values[key];

                    if (type === 'text') {
                        doc.querySelectorAll('*').forEach(element => {
                            Array.from(element.attributes || []).forEach(attribute => {
                                if (!attribute.name.startsWith('data-cc-t') || attribute.value !== key) return;

                                const index = parseInt(attribute.name.slice('data-cc-t'.length), 10) || 1;
                                let seen = 0;

                                element.childNodes.forEach(node => {
                                    if (node.nodeType !== 3) return;
                                    seen++;
                                    if (seen === index) node.nodeValue = value;
                                });
                            });
                        });
                    }

                    if (type === 'image') {
                        doc.querySelectorAll(`[data-cc-img="${key}"]`).forEach(element => {
                            if (value && value.src) element.setAttribute('src', value.src);
                            element.setAttribute('alt', (value && value.alt) || '');
                        });
                    }

                    if (type === 'link') {
                        doc.querySelectorAll(`[data-cc-link="${key}"]`).forEach(element => {
                            element.setAttribute('href', value);
                        });
                    }
                },

                async uploadImage(event, key) {
                    const file = event.target.files && event.target.files[0];
                    if (!file) return;

                    const url = await this.upload(file, key);

                    if (url) {
                        this.setImage(key, 'src', url);
                    }

                    event.target.value = '';
                },

                async uploadOgImage(event) {
                    const file = event.target.files && event.target.files[0];
                    if (!file) return;

                    const url = await this.upload(file, 'og');

                    if (url) {
                        this.seo.og_image = url;
                    }

                    event.target.value = '';
                },

                async upload(file, prefix) {
                    if (file.size > this.maxUploadMb * 1024 * 1024) {
                        this.toast(`That image is too large. Max ${this.maxUploadMb} MB.`);
                        return null;
                    }

                    const body = new FormData();
                    body.append('file', file);
                    body.append('prefix', prefix);

                    try {
                        const response = await fetch(this.uploadUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': this.csrf,
                                'Accept': 'application/json',
                            },
                            body,
                        });

                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            this.toast(data.errors?.file?.[0] || data.message || 'Could not upload that image.');
                            return null;
                        }

                        return data.url;
                    } catch (error) {
                        this.toast('Could not upload that image.');
                        return null;
                    }
                },

                async save() {
                    this.saving = true;

                    try {
                        const response = await fetch(this.saveUrl, {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': this.csrf,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ values: this.values, shared: this.shared, colors: this.colorValues }),
                        });

                        if (!response.ok) throw new Error('Save failed');

                        this.dirty = false;
                        this.toast('Saved');
                    } catch (error) {
                        this.toast('Could not save changes.');
                    } finally {
                        this.saving = false;
                    }
                },

                toast(message) {
                    this.status = message;

                    if (this.statusTimer) clearTimeout(this.statusTimer);
                    this.statusTimer = setTimeout(() => { this.status = ''; }, 3000);
                },
            };
        }
    </script>
@endsection
