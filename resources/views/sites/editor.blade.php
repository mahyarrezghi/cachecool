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
            'logoUrl' => route('sites.logo.update', $site),
            'logo' => $site->settings['logo'] ?? null,
            'footerLogo' => $site->settings['footer_logo'] ?? null,
            'csrf' => csrf_token(),
            'seo' => (object) $seo,
            'maxUploadMb' => max(1, (int) round((int) (\App\Support\Settings::get('max_upload_kb') ?? config('sites.max_upload_kb', 5120)) / 1024)),
            'maxImageDimension' => max(1, (int) (\App\Support\Settings::get('image_max_dimension') ?? config('sites.image_max_dimension', 2400))),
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
            <a href="{{ route('sites.index') }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; Websites</a>
            <div class="h-6 w-px bg-gray-200"></div>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-gray-900">{{ $site->name }}</p>
                <p class="truncate text-xs text-gray-600">{{ $site->primaryUrl() }}</p>
            </div>

            <nav class="flex flex-wrap items-center gap-1" aria-label="Pages">
                @foreach ($pages as $item)
                    <a href="{{ $item['url'] }}"
                       @if ($item['active']) aria-current="page" @endif
                       class="inline-flex min-h-[44px] items-center rounded-md px-2.5 py-1 text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $item['active'] ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">
                        {{ $item['title'] }}
                    </a>
                @endforeach
            </nav>

            <div class="ml-auto flex flex-wrap items-center gap-3">
                <a href="{{ route('sites.copy.show', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Copy assistant</a>
                <details class="relative">
                    <summary class="inline-flex min-h-[44px] cursor-pointer list-none items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Logos</summary>
                    <div class="absolute right-0 z-20 mt-2 w-80 space-y-4 rounded-lg border border-gray-200 bg-white p-4 shadow-lg">
                        <div class="space-y-1">
                            <p class="text-xs font-semibold text-gray-900">Header logo</p>
                            <div class="flex flex-wrap items-center gap-2">
                                <template x-if="logo">
                                    <img :src="logo" alt="" class="h-8 w-auto max-w-[6rem] object-contain">
                                </template>
                                <label class="cursor-pointer rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-within:ring-2 focus-within:ring-brand-500">
                                    Upload
                                    <input type="file" accept=".png,.jpg,.jpeg,.webp" class="sr-only" @change="uploadLogo($event, 'header')">
                                </label>
                                <button type="button" x-show="logo" @click="removeLogo('header')"
                                        class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Remove</button>
                            </div>
                            <p class="text-xs text-gray-600">Used in the header and as the footer fallback.</p>
                        </div>

                        <div class="space-y-1">
                            <p class="text-xs font-semibold text-gray-900">Footer logo</p>
                            <div class="flex flex-wrap items-center gap-2">
                                <template x-if="footerLogo">
                                    <img :src="footerLogo" alt="" class="h-8 w-auto max-w-[6rem] object-contain">
                                </template>
                                <span x-show="! footerLogo && logo" class="text-xs text-gray-600">Using header logo</span>
                                <label class="cursor-pointer rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-within:ring-2 focus-within:ring-brand-500">
                                    Upload
                                    <input type="file" accept=".png,.jpg,.jpeg,.webp" class="sr-only" @change="uploadLogo($event, 'footer')">
                                </label>
                                <button type="button" x-show="footerLogo" @click="removeLogo('footer')"
                                        class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Remove</button>
                            </div>
                        </div>
                    </div>
                </details>
                <div class="flex rounded-md bg-gray-100 p-1 text-xs lg:hidden" role="group" aria-label="Editor panel">
                    <button type="button" @click="panel = 'fields'" :aria-pressed="panel === 'fields'"
                            class="rounded px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                            :class="panel === 'fields' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">Fields</button>
                    <button type="button" @click="panel = 'preview'" :aria-pressed="panel === 'preview'"
                            class="rounded px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                            :class="panel === 'preview' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">Preview</button>
                </div>
                <span class="text-xs text-gray-600" x-show="status" x-text="status" role="status" aria-live="polite"></span>
                <label class="flex items-center gap-2 text-xs text-gray-600" x-show="sharedKeys.length > 0" title="Update the same field on every page">
                    <input type="checkbox" x-model="shared" class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                    Apply to all pages
                </label>
                <a href="{{ $site->primaryUrl() }}" target="_blank" rel="noopener"
                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">View site</a>
                <button type="button" @click="save()" :disabled="saving"
                        class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-4 py-1.5 text-sm font-semibold text-white shadow-xs hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:opacity-50"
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
                                class="flex-1 rounded px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="tab === 'content' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">Content</button>
                        <button type="button" @click="tab = 'colors'" :aria-pressed="tab === 'colors'"
                                class="flex-1 rounded px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="tab === 'colors' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">Colors</button>
                        <button type="button" @click="tab = 'seo'" :aria-pressed="tab === 'seo'"
                                class="flex-1 rounded px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="tab === 'seo' ? 'bg-white font-medium text-gray-900 shadow-xs' : 'text-gray-600'">SEO</button>
                    </div>
                    <input id="editor-search" type="search" x-model="search" placeholder="Search fields…" aria-label="Search fields" x-show="tab === 'content'"
                           class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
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
                                                          class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500"></textarea>
                                                <input x-show="!field.long" type="text" :value="values[field.key]"
                                                       :aria-label="field.label"
                                                       @input="setText(field.key, $event.target.value)"
                                                       class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                            </div>
                                        </template>

                                        <template x-if="field.type === 'link'">
                                            <div class="mt-1">
                                                <input type="text" :value="values[field.key]"
                                                       :aria-label="field.label"
                                                       @input="setLink(field.key, $event.target.value)"
                                                       placeholder="/about or https://example.com"
                                                       class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                            </div>
                                        </template>

                                        <template x-if="field.type === 'price'">
                                            <div class="mt-1">
                                                <input type="number" :value="values[field.key]"
                                                       :min="field.min" :max="field.max" :step="field.step"
                                                       :aria-label="field.label"
                                                       @input="setPrice(field.key, $event.target.value)"
                                                       class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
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
                                                               class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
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
                                                       class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                            </div>
                                        </template>

                                        <template x-if="field.type === 'list'">
                                            <div class="mt-1 space-y-3 rounded-md border border-gray-200 bg-gray-50 p-3">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="text-xs text-gray-600" x-text="((values[field.key] || []).length) + ' items'"></span>
                                                    <button type="button" @click="addItem(field.key)"
                                                            class="min-h-[32px] rounded border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Add item</button>
                                                </div>

                                                <template x-for="(item, index) in (values[field.key] || [])" :key="field.key + '-' + index">
                                                    <div :id="'list-item-' + field.key + '|' + index"
                                                         class="space-y-3 rounded border border-gray-200 bg-white p-3"
                                                         :class="activeField === (field.key + '|' + index) ? 'ring-2 ring-brand-500' : ''">
                                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                                            <span class="text-xs font-semibold text-gray-800" x-text="itemLabel(field, item, index)"></span>
                                                            <div class="flex items-center gap-1">
                                                                <select x-show="field.variants.length > 1" :value="item._variant"
                                                                        @change="changeVariant(field.key, index, $event.target.value)"
                                                                        :aria-label="field.label + ' style'"
                                                                        class="rounded border-gray-300 py-1 pl-2 pr-7 text-xs focus:border-brand-500 focus:ring-brand-500">
                                                                    <template x-for="variant in field.variants" :key="variant.id">
                                                                        <option :value="variant.id" x-text="variant.label"></option>
                                                                    </template>
                                                                </select>
                                                                <button type="button" @click="moveItem(field.key, index, -1)" :disabled="index === 0"
                                                                        :aria-label="'Move ' + field.label + ' item up'"
                                                                        class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-40">↑</button>
                                                                <button type="button" @click="moveItem(field.key, index, 1)" :disabled="index === (values[field.key] || []).length - 1"
                                                                        :aria-label="'Move ' + field.label + ' item down'"
                                                                        class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-40">↓</button>
                                                                <button type="button" @click="removeItem(field.key, index)"
                                                                        :aria-label="'Remove ' + field.label + ' item'"
                                                                        class="rounded border border-red-200 px-2 py-1 text-xs text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500">×</button>
                                                            </div>
                                                        </div>

                                                        <template x-for="sub in variantFields(field, item)" :key="sub.key">
                                                            <div>
                                                                <template x-if="sub.type === 'list'">
                                                                    <div class="space-y-2 rounded border border-gray-200 bg-gray-50 p-2">
                                                                        <div class="flex items-center justify-between gap-2">
                                                                            <span class="text-[11px] font-semibold uppercase tracking-wide text-gray-600" x-text="sub.label"></span>
                                                                            <button type="button" @click="addNestedItem(field.key, index, sub.key)"
                                                                                    class="rounded border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Add</button>
                                                                        </div>
                                                                        <template x-for="(nested, nIndex) in (item[sub.key] || [])" :key="sub.key + '-' + nIndex">
                                                                            <div :id="'list-item-' + field.key + '|' + index + '|' + sub.key + '|' + nIndex"
                                                                                 class="space-y-2 rounded border border-gray-200 bg-white p-2"
                                                                                 :class="activeField === (field.key + '|' + index + '|' + sub.key + '|' + nIndex) ? 'ring-2 ring-brand-500' : ''">
                                                                                <div class="flex items-center justify-between gap-2">
                                                                                    <span class="text-xs font-medium text-gray-700" x-text="itemLabel(sub, nested, nIndex)"></span>
                                                                                    <div class="flex items-center gap-1">
                                                                                        <button type="button" @click="moveNestedItem(field.key, index, sub.key, nIndex, -1)" :disabled="nIndex === 0"
                                                                                                :aria-label="'Move ' + sub.label + ' item up'"
                                                                                                class="rounded border border-gray-300 px-2 py-0.5 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-40">↑</button>
                                                                                        <button type="button" @click="moveNestedItem(field.key, index, sub.key, nIndex, 1)" :disabled="nIndex === (item[sub.key] || []).length - 1"
                                                                                                :aria-label="'Move ' + sub.label + ' item down'"
                                                                                                class="rounded border border-gray-300 px-2 py-0.5 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-40">↓</button>
                                                                                        <button type="button" @click="removeNestedItem(field.key, index, sub.key, nIndex)"
                                                                                                :aria-label="'Remove ' + sub.label + ' item'"
                                                                                                class="rounded border border-red-200 px-2 py-0.5 text-xs text-red-700 hover:bg-red-50">×</button>
                                                                                    </div>
                                                                                </div>

                                                                                <template x-for="nfield in variantFields(sub, nested)" :key="nfield.key">
                                                                                    <div>
                                                                                        <template x-if="nfield.type === 'text'">
                                                                                            <div>
                                                                                                <label class="text-[11px] text-gray-600" x-text="nfield.label"></label>
                                                                                                <textarea x-show="nfield.long" :value="nested[nfield.key]" rows="2"
                                                                                                          @input="setNestedItem(field.key, index, sub.key, nIndex, nfield.key, 'text', $event.target.value)"
                                                                                                          class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500"></textarea>
                                                                                                <input x-show="!nfield.long" type="text" :value="nested[nfield.key]"
                                                                                                       @input="setNestedItem(field.key, index, sub.key, nIndex, nfield.key, 'text', $event.target.value)"
                                                                                                       class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                                            </div>
                                                                                        </template>
                                                                                        <template x-if="nfield.type === 'link'">
                                                                                            <div>
                                                                                                <label class="text-[11px] text-gray-600" x-text="nfield.label"></label>
                                                                                                <input type="text" :value="nested[nfield.key]"
                                                                                                       @input="setNestedItem(field.key, index, sub.key, nIndex, nfield.key, 'link', $event.target.value)"
                                                                                                       class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                                            </div>
                                                                                        </template>
                                                                                        <template x-if="nfield.type === 'image'">
                                                                                            <div class="space-y-1">
                                                                                                <input type="text" :value="nested[nfield.key] ? nested[nfield.key].src : ''"
                                                                                                       :aria-label="'Image URL for ' + nfield.label"
                                                                                                       @input="setNestedItem(field.key, index, sub.key, nIndex, nfield.key, 'image', $event.target.value, 'src')"
                                                                                                       class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                                                <div class="flex items-center gap-2">
                                                                                                    <label class="cursor-pointer rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                                                                                        Upload
                                                                                                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only"
                                                                                                               @change="uploadNestedImage($event, field.key, index, sub.key, nIndex, nfield.key)">
                                                                                                    </label>
                                                                                                    <input type="text" placeholder="Alt text" :value="nested[nfield.key] ? nested[nfield.key].alt : ''"
                                                                                                           @input="setNestedItem(field.key, index, sub.key, nIndex, nfield.key, 'image', $event.target.value, 'alt')"
                                                                                                           class="min-w-0 flex-1 rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                                                </div>
                                                                                            </div>
                                                                                        </template>
                                                                                    </div>
                                                                                </template>
                                                                            </div>
                                                                        </template>
                                                                    </div>
                                                                </template>

                                                                <template x-if="sub.type === 'text'">
                                                                    <div>
                                                                        <label class="text-xs text-gray-600" x-text="sub.label"></label>
                                                                        <textarea x-show="sub.long" :value="item[sub.key]" rows="2"
                                                                                  @input="setListItem(field.key, index, sub.key, 'text', $event.target.value)"
                                                                                  class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500"></textarea>
                                                                        <input x-show="!sub.long" type="text" :value="item[sub.key]"
                                                                               @input="setListItem(field.key, index, sub.key, 'text', $event.target.value)"
                                                                               class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                    </div>
                                                                </template>

                                                                <template x-if="sub.type === 'link'">
                                                                    <div>
                                                                        <label class="text-xs text-gray-600" x-text="sub.label"></label>
                                                                        <input type="text" :value="item[sub.key]"
                                                                               @input="setListItem(field.key, index, sub.key, 'link', $event.target.value)"
                                                                               class="block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                    </div>
                                                                </template>

                                                                <template x-if="sub.type === 'image'">
                                                                    <div class="space-y-1">
                                                                        <div class="flex gap-2">
                                                                            <div class="h-12 w-16 shrink-0 overflow-hidden rounded border border-gray-200 bg-gray-50">
                                                                                <template x-if="item[sub.key] && item[sub.key].src">
                                                                                    <img :src="item[sub.key].src" alt="" class="h-full w-full object-cover">
                                                                                </template>
                                                                            </div>
                                                                            <div class="min-w-0 flex-1 space-y-1">
                                                                                <input type="text" :value="item[sub.key] ? item[sub.key].src : ''"
                                                                                       :aria-label="'Image URL for ' + sub.label"
                                                                                       @input="setListItem(field.key, index, sub.key, 'image', $event.target.value, 'src')"
                                                                                       class="block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                                <div class="flex items-center gap-2">
                                                                                    <label class="cursor-pointer rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                                                                        Upload
                                                                                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only"
                                                                                               @change="uploadListItem($event, field.key, index, sub.key)">
                                                                                    </label>
                                                                                    <input type="text" placeholder="Alt text" :value="item[sub.key] ? item[sub.key].alt : ''"
                                                                                           @input="setListItem(field.key, index, sub.key, 'image', $event.target.value, 'alt')"
                                                                                           class="min-w-0 flex-1 rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </template>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>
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
                                       class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            </div>
                            <button type="button" @click="resetColor(color.key)" :disabled="colorValues[color.key] === color.default"
                                    class="min-h-[32px] shrink-0 rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-40">Reset</button>
                        </div>
                    </template>

                    <p class="py-6 text-sm text-gray-500" x-show="colors.length === 0">
                        This template has no editable colors.
                    </p>

                    <button type="button" @click="resetAllColors()" x-show="colors.length > 0"
                            class="mt-5 inline-flex min-h-[44px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">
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
                                   class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <p class="mt-1 text-right text-xs text-gray-600"><span x-text="(seo.title || '').length">0</span> / 255</p>
                        </div>

                        <div>
                            <label class="text-xs font-medium text-gray-700" for="seo-description">Meta description</label>
                            <textarea id="seo-description" name="description" rows="3" x-model="seo.description" maxlength="500"
                                      class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-brand-500 focus:ring-brand-500"></textarea>
                            <p class="mt-1 text-right text-xs text-gray-600"><span x-text="(seo.description || '').length">0</span> / 500</p>
                        </div>

                        <div>
                            <label class="text-xs font-medium text-gray-700" for="seo-og">Social share image</label>
                            <input id="seo-og" name="og_image" type="text" x-model="seo.og_image"
                                   class="mt-1 block w-full rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <label class="mt-2 inline-flex cursor-pointer items-center rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-within:ring-2 focus-within:ring-brand-500">
                                Upload image
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only"
                                       @change="uploadOgImage($event)">
                            </label>
                            <p class="mt-1 text-xs text-gray-600">Recommended 1200 × 630 px. Max <span x-text="maxUploadMb"></span> MB.</p>
                        </div>

                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="noindex" value="1" x-model="seo.noindex"
                                   class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                            Hide this page from search engines
                        </label>

                        <div>
                            <button type="submit" class="inline-flex min-h-[44px] items-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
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
                        <button type="button" @click="mobile = false; fitPreview(false)" :aria-pressed="! mobile"
                                class="min-h-[32px] rounded px-2 py-1 text-xs focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="!mobile ? 'bg-white font-medium shadow-xs' : 'text-gray-600'">Desktop</button>
                        <button type="button" @click="mobile = true; fitPreview(true)" :aria-pressed="mobile"
                                class="min-h-[32px] rounded px-2 py-1 text-xs focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="mobile ? 'bg-white font-medium shadow-xs' : 'text-gray-600'">Mobile</button>
                        <button type="button" @click="refreshPreview()" class="min-h-[32px] rounded px-2 py-1 text-xs text-gray-600 hover:bg-white focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Refresh</button>
                    </div>
                </div>
                <div class="min-h-0 flex-1 overflow-auto p-4">
                    <div x-ref="previewArea" class="h-full w-full overflow-hidden">
                        <div class="mx-auto h-full transition-[max-width] duration-200 motion-reduce:transition-none"
                             :style="previewShellStyle(mobile)">
                            <iframe x-ref="preview" :src="previewUrl" @load="onPreviewLoad()"
                                    class="block rounded-lg border border-gray-300 bg-white shadow-xs"
                                    :style="previewFrameStyle(mobile)"
                                    title="Site preview"></iframe>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function siteEditor(config) {
            return {
                ...devicePreview(),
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
                logoUrl: config.logoUrl,
                logo: config.logo || null,
                footerLogo: config.footerLogo || null,
                maxUploadMb: config.maxUploadMb || 5,
                maxImageDimension: config.maxImageDimension || 2400,
                csrf: config.csrf,
                seo: config.seo || {},

                get filteredSections() {
                    const query = this.search.trim().toLowerCase();

                    return this.sections
                        .map(section => ({
                            ...section,
                            fields: section.fields.filter(field => {
                                if (!query) return true;
                                const text = value => {
                                    if (typeof value === 'string') return value;
                                    if (Array.isArray(value)) return value.map(text).join(' ');
                                    if (value && typeof value === 'object') return Object.values(value).map(text).join(' ');
                                    return '';
                                };
                                const haystack = [field.label, section.label, field.type, field.default, this.values[field.key]]
                                    .map(text).join(' ').toLowerCase();
                                return haystack.includes(query);
                            }),
                        }))
                        .filter(section => section.fields.length > 0);
                },

                init() {
                    this.mountPreview(() => this.mobile);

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

                setPrice(key, value) {
                    const number = Number(value);

                    if (!Number.isFinite(number)) return;

                    this.values[key] = number;
                    this.markDirty();
                    this.patchPrices();
                },

                formatPrice(value) {
                    return Number(value.toFixed(2)).toLocaleString('en-US', { maximumFractionDigits: 2 });
                },

                patchPrices() {
                    const doc = this.previewDocument();

                    if (!doc || !doc.body) return;

                    const prices = {};

                    for (const section of this.sections) {
                        for (const field of section.fields) {
                            if (field.type !== 'price') continue;

                            const key = field.price_key || field.key.replace(/^price\./, '');
                            const value = Number(this.values[field.key]);

                            if (Number.isFinite(value)) prices[key] = value;
                        }
                    }

                    doc.body.dataset.ccPricing = JSON.stringify(prices);

                    const applyLabels = root => {
                        root.querySelectorAll('[data-cc-price-text]').forEach(element => {
                            const key = element.getAttribute('data-cc-price-text');
                            const value = prices[key];

                            if (!Number.isFinite(value)) return;

                            const format = element.getAttribute('data-cc-price-format') || '{value}';
                            element.textContent = format.replace('{value}', this.formatPrice(value));
                        });
                    };

                    applyLabels(doc);
                    doc.querySelectorAll('template').forEach(template => {
                        if (template.content) applyLabels(template.content);
                    });

                    const EventCtor = doc.defaultView ? doc.defaultView.CustomEvent : CustomEvent;
                    doc.dispatchEvent(new EventCtor('cc:pricing', { detail: prices }));
                },

                setImage(key, property, value) {
                    this.values[key] = { ...(this.values[key] || {}), [property]: value };
                    this.markDirty();
                    this.patch(key, 'image');
                },

                listFieldByKey(key, fields = null) {
                    const list = fields || this.sections.flatMap(section => section.fields);

                    for (const field of list) {
                        if (field.key === key) return field;

                        if (field.type === 'list') {
                            for (const variant of field.variants || []) {
                                const found = this.listFieldByKey(key, variant.fields || []);
                                if (found) return found;
                            }
                        }
                    }

                    return null;
                },

                variantFor(field, item) {
                    return (field.variants || []).find(variant => variant.id === item._variant)
                        || (field.variants || [])[0]
                        || { fields: [] };
                },

                variantFields(field, item) {
                    return this.variantFor(field, item).fields || [];
                },

                defaultItem(field) {
                    const existing = this.values[field.key] || [];

                    if (existing.length) {
                        return JSON.parse(JSON.stringify(existing[existing.length - 1]));
                    }

                    if (field.default_items && field.default_items.length) {
                        return JSON.parse(JSON.stringify(field.default_items[0]));
                    }

                    const variant = (field.variants || [])[0] || { id: 'v', fields: [] };
                    const item = { _variant: variant.id };

                    for (const sub of variant.fields || []) {
                        item[sub.key] = sub.type === 'list'
                            ? JSON.parse(JSON.stringify(sub.default_items || []))
                            : (sub.type === 'image' ? { ...(sub.default || {}) } : sub.default);
                    }

                    return item;
                },

                itemLabel(field, item, index) {
                    const fields = this.variantFields(field, item);
                    const text = fields.find(sub => sub.type === 'text' && ['h1', 'h2', 'h3', 'h4'].includes(sub.tag))
                        || fields.find(sub => sub.type === 'text');
                    const value = text ? item[text.key] : '';

                    return value ? String(value).slice(0, 50) : field.label + ' ' + (index + 1);
                },

                addItem(key) {
                    const field = this.listFieldByKey(key);

                    if (!field) return;

                    this.values[key] = this.values[key] || [];
                    this.values[key].push(this.defaultItem(field));
                    this.markDirty();
                    this.rebuildList(key);
                },

                removeItem(key, index) {
                    if (!this.values[key]) return;

                    this.values[key].splice(index, 1);
                    this.markDirty();
                    this.rebuildList(key);
                },

                moveItem(key, index, direction) {
                    const items = this.values[key] || [];
                    const target = index + direction;

                    if (target < 0 || target >= items.length) return;

                    [items[index], items[target]] = [items[target], items[index]];
                    this.markDirty();
                    this.rebuildList(key);
                },

                changeVariant(key, index, variantId) {
                    const field = this.listFieldByKey(key);
                    const item = (this.values[key] || [])[index];

                    if (!field || !item) return;

                    const variant = (field.variants || []).find(entry => entry.id === variantId);

                    if (!variant) return;

                    item._variant = variant.id;

                    for (const sub of variant.fields || []) {
                        if (!(sub.key in item)) {
                            item[sub.key] = sub.type === 'list'
                                ? JSON.parse(JSON.stringify(sub.default_items || []))
                                : (sub.type === 'image' ? { ...(sub.default || {}) } : sub.default);
                        }
                    }

                    this.markDirty();
                    this.rebuildList(key);
                },

                addNestedItem(outerKey, outerIndex, nestedKey) {
                    const outerField = this.listFieldByKey(outerKey);
                    const outerItem = (this.values[outerKey] || [])[outerIndex];

                    if (!outerField || !outerItem) return;

                    const nestedField = this.variantFields(outerField, outerItem).find(sub => sub.key === nestedKey);

                    if (!nestedField) return;

                    outerItem[nestedKey] = outerItem[nestedKey] || [];
                    outerItem[nestedKey].push(this.defaultItem(nestedField));
                    this.markDirty();
                    this.rebuildList(outerKey);
                },

                removeNestedItem(outerKey, outerIndex, nestedKey, nestedIndex) {
                    const outerItem = (this.values[outerKey] || [])[outerIndex];

                    if (!outerItem || !outerItem[nestedKey]) return;

                    outerItem[nestedKey].splice(nestedIndex, 1);
                    this.markDirty();
                    this.rebuildList(outerKey);
                },

                moveNestedItem(outerKey, outerIndex, nestedKey, nestedIndex, direction) {
                    const outerItem = (this.values[outerKey] || [])[outerIndex];
                    const items = outerItem ? (outerItem[nestedKey] || []) : [];
                    const target = nestedIndex + direction;

                    if (target < 0 || target >= items.length) return;

                    [items[nestedIndex], items[target]] = [items[target], items[nestedIndex]];
                    this.markDirty();
                    this.rebuildList(outerKey);
                },

                setListItem(key, index, fieldKey, type, value, property = null) {
                    const item = (this.values[key] || [])[index];

                    if (!item) return;

                    if (type === 'image') {
                        item[fieldKey] = { ...(item[fieldKey] || {}), [property]: value };
                    } else {
                        item[fieldKey] = value;
                    }

                    this.markDirty();
                    this.rebuildList(key);
                },

                setNestedItem(outerKey, outerIndex, nestedKey, nestedIndex, fieldKey, type, value, property = null) {
                    const outerItem = (this.values[outerKey] || [])[outerIndex];
                    const item = outerItem ? (outerItem[nestedKey] || [])[nestedIndex] : null;

                    if (!item) return;

                    if (type === 'image') {
                        item[fieldKey] = { ...(item[fieldKey] || {}), [property]: value };
                    } else {
                        item[fieldKey] = value;
                    }

                    this.markDirty();
                    this.rebuildList(outerKey);
                },

                async uploadListItem(event, key, index, fieldKey) {
                    const raw = event.target.files && event.target.files[0];
                    if (!raw) return;

                    const file = await this.cropForUpload(raw, this.listFieldByKey(fieldKey));
                    event.target.value = '';
                    if (!file) return;

                    const url = await this.upload(file, key + '-' + index + '-' + fieldKey);

                    if (url) {
                        this.setListItem(key, index, fieldKey, 'image', url, 'src');
                    }
                },

                async uploadNestedImage(event, outerKey, outerIndex, nestedKey, nestedIndex, fieldKey) {
                    const raw = event.target.files && event.target.files[0];
                    if (!raw) return;

                    const file = await this.cropForUpload(raw, this.listFieldByKey(fieldKey));
                    event.target.value = '';
                    if (!file) return;

                    const url = await this.upload(file, outerKey + '-' + outerIndex + '-' + nestedKey + '-' + nestedIndex + '-' + fieldKey);

                    if (url) {
                        this.setNestedItem(outerKey, outerIndex, nestedKey, nestedIndex, fieldKey, 'image', url, 'src');
                    }
                },

                previewDocument() {
                    try {
                        return this.$refs.preview ? this.$refs.preview.contentDocument : null;
                    } catch (error) {
                        return null;
                    }
                },

                rebuildList(key) {
                    const doc = this.previewDocument();
                    const field = this.listFieldByKey(key);

                    if (!doc || !field) return;

                    const container = doc.querySelector('[data-cc-list-key="' + key + '"]');

                    if (container) {
                        this.rebuildListInto(container, field, this.values[key] || []);
                    }
                },

                rebuildListInto(container, field, items, pathPrefix = '', bank = null) {
                    const doc = container.ownerDocument;
                    bank = bank || (doc ? doc.querySelector('[data-cc-list-templates]') : null);

                    Array.from(container.children || [])
                        .filter(node => node.hasAttribute && (node.hasAttribute('data-cc-list-item') || node.hasAttribute('data-cc-item')))
                        .forEach(node => node.remove());

                    (items || []).forEach((item, index) => {
                        if (!item || !bank) return;

                        const variantId = item._variant || ((field.variants || [])[0] || {}).id;
                        let template = bank.querySelector('template[data-cc-list-template="' + field.key + '"][data-cc-variant="' + variantId + '"]');

                        if (!template) {
                            template = bank.querySelector('template[data-cc-list-template="' + field.key + '"]');
                        }

                        if (!template || !template.content || !template.content.firstElementChild) return;

                        const itemPath = (pathPrefix ? pathPrefix + '|' : '') + field.key + '|' + index;
                        const node = template.content.firstElementChild.cloneNode(true);
                        node.setAttribute('data-cc-list-item', '');
                        node.setAttribute('data-cc-list-index', String(index));
                        node.setAttribute('data-cc-list-variant', variantId || '');
                        node.setAttribute('data-cc-list-item-key', itemPath);
                        this.fillListItem(node, field, item, itemPath, bank);
                        container.appendChild(node);
                    });

                    this.syncActive(container);
                },

                fillListItem(node, field, item, itemPath = '', bank = null) {
                    const variant = this.variantFor(field, item);

                    for (const sub of variant.fields || []) {
                        if (sub.type === 'list') {
                            const nested = node.querySelector('[data-cc-list-key="' + sub.key + '"]');

                            if (nested) {
                                this.rebuildListInto(nested, sub, item[sub.key] || sub.default_items || [], itemPath, bank);
                            }

                            continue;
                        }

                        const value = Object.prototype.hasOwnProperty.call(item, sub.key) ? item[sub.key] : sub.default;
                        this.fillTemplateField(node, sub, value);
                    }
                },

                fillTemplateField(node, field, value) {
                    const elements = [node, ...node.querySelectorAll('*')];

                    if (field.type === 'text') {
                        elements.forEach(element => {
                            Array.from(element.attributes || []).forEach(attribute => {
                                if (!attribute.name.startsWith('data-cc-t') || attribute.value !== field.key) return;

                                const index = parseInt(attribute.name.slice('data-cc-t'.length), 10) || 1;
                                let seen = 0;

                                element.childNodes.forEach(child => {
                                    if (child.nodeType !== 3) return;
                                    seen++;
                                    if (seen === index) child.nodeValue = value == null ? '' : String(value);
                                });
                            });
                        });
                    }

                    if (field.type === 'image') {
                        elements.filter(element => element.matches && element.matches('[data-cc-img="' + field.key + '"]')).forEach(element => {
                            if (value && value.src) element.setAttribute('src', value.src);
                            element.setAttribute('alt', (value && value.alt) || '');
                        });
                    }

                    if (field.type === 'link') {
                        elements.filter(element => element.matches && element.matches('[data-cc-link="' + field.key + '"]')).forEach(element => {
                            const href = value == null ? '' : String(value);
                            const target = this.resolveHrefPath(href);
                            element.setAttribute('href', href);

                            if (target) element.setAttribute('data-cc-target', target);
                            else element.removeAttribute('data-cc-target');
                        });
                    }
                },

                syncActive(container) {
                    const activeClass = container.getAttribute('data-cc-active-class');
                    const current = container.getAttribute('data-cc-list-current');

                    if (!activeClass || !current) return;

                    const tokens = activeClass.split(/\s+/).filter(Boolean);

                    container.querySelectorAll('a').forEach(anchor => {
                        const classes = (anchor.getAttribute('class') || '').split(/\s+/).filter(token => token && !tokens.includes(token));
                        if (classes.length) anchor.setAttribute('class', classes.join(' '));
                        else anchor.removeAttribute('class');
                        anchor.removeAttribute('aria-current');
                    });

                    container.querySelectorAll('a').forEach(anchor => {
                        if (!this.linkTargetsPath(anchor, current)) return;

                        const classes = (anchor.getAttribute('class') || '').split(/\s+/).filter(Boolean);
                        tokens.forEach(token => { if (!classes.includes(token)) classes.push(token); });
                        anchor.setAttribute('class', classes.join(' '));
                        anchor.setAttribute('aria-current', 'page');
                    });
                },

                resolveHrefPath(href) {
                    if (!href || href.startsWith('#')) return null;
                    if (/^(https?:|mailto:|tel:|javascript:)/i.test(href)) return null;

                    const clean = href.split(/[?#]/)[0].replace(/^\.\//, '');

                    if (clean === '' || clean === 'index.html' || clean === 'index.htm') return '/';
                    if (clean.startsWith('/')) return clean.replace(/\.html?$/, '');
                    if (/\.html?$/.test(clean)) return '/' + clean.replace(/\.html?$/, '');

                    return null;
                },

                linkTargetsPath(anchor, path) {
                    const target = anchor.getAttribute('data-cc-target');

                    if (target) return target === path;

                    const href = anchor.getAttribute('href') || '';
                    const resolved = this.resolveHrefPath(href);

                    if (resolved) return resolved === path;

                    try {
                        const url = new URL(href, this.previewUrl);
                        const page = url.searchParams.get('page');

                        if (page !== null) return page === path;

                        return url.pathname === path;
                    } catch (error) {
                        return false;
                    }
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

                        this.patchPrices();
                    } catch (error) {
                        // Preview is same-origin; failures fall back to the refresh button.
                    }
                },

                previewFieldKey(target) {
                    for (let node = target; node && node.nodeType === 1; node = node.parentElement) {
                        if (node.dataset.ccListItemKey) return node.dataset.ccListItemKey;
                        if (node.dataset.ccPrice) return node.dataset.ccPrice;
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
                    const isListItem = key.includes('|');

                    if (!isListItem && !this.fieldByKey(key)) return;

                    this.tab = 'content';
                    this.panel = 'fields';

                    if (isListItem) {
                        this.search = '';
                    } else if (!this.filteredSections.some(section => section.fields.some(field => field.key === key))) {
                        this.search = '';
                    }

                    this.activeField = key;

                    this.$nextTick(() => {
                        const element = document.getElementById(isListItem ? 'list-item-' + key : 'field-' + key);
                        if (!element) return;

                        const details = element.closest('details');
                        if (details) details.open = true;

                        element.scrollIntoView({ block: 'center' });

                        const input = Array.from(element.querySelectorAll('input:not([type=file]):not([type=checkbox]), textarea'))
                            .find(node => node.offsetParent !== null);
                        if (input) input.focus({ preventScroll: true });
                    });

                    if (this.activeFieldTimer) clearTimeout(this.activeFieldTimer);
                    this.activeFieldTimer = setTimeout(() => { this.activeField = null; }, 2500);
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
                    const raw = event.target.files && event.target.files[0];
                    if (!raw) return;

                    const file = await this.cropForUpload(raw, this.fieldByKey(key));
                    event.target.value = '';
                    if (!file) return;

                    const url = await this.upload(file, key);

                    if (url) {
                        this.setImage(key, 'src', url);
                    }
                },

                async uploadOgImage(event) {
                    const raw = event.target.files && event.target.files[0];
                    if (!raw) return;

                    const file = await this.cropForUpload(raw, { width: 1200, height: 630 });
                    event.target.value = '';
                    if (!file) return;

                    const url = await this.upload(file, 'og');

                    if (url) {
                        this.seo.og_image = url;
                    }
                },

                async cropForUpload(file, field) {
                    const width = Number(field && field.width);
                    const height = Number(field && field.height);

                    if (!width || !height || width <= 0 || height <= 0 || file.type === 'image/gif' || typeof window.cropImage !== 'function') {
                        return file;
                    }

                    return window.cropImage(file, {
                        aspectRatio: width / height,
                        maxDimension: this.maxImageDimension,
                    });
                },

                async upload(file, prefix, endpoint = this.uploadUrl, method = 'POST', target = null) {
                    if (file.size > this.maxUploadMb * 1024 * 1024) {
                        this.toast(`That image is too large. Max ${this.maxUploadMb} MB.`);
                        return null;
                    }

                    const body = new FormData();
                    body.append('file', file);
                    body.append('prefix', prefix);

                    if (target) {
                        body.append('target', target);
                    }

                    if (method !== 'POST') {
                        body.append('_method', method);
                    }

                    try {
                        const response = await fetch(endpoint, {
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

                async uploadLogo(event, target) {
                    const file = event.target.files && event.target.files[0];

                    if (!file) return;

                    const url = await this.upload(file, target === 'footer' ? 'footer-logo' : 'logo', this.logoUrl, 'PATCH', target);
                    event.target.value = '';

                    if (!url) return;

                    if (target === 'footer') {
                        this.footerLogo = url;
                    } else {
                        this.logo = url;
                    }

                    this.refreshPreview();
                    this.toast(target === 'footer' ? 'Footer logo saved' : 'Header logo saved');
                },

                async removeLogo(target) {
                    try {
                        const response = await fetch(this.logoUrl, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': this.csrf,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ target, remove: true }),
                        });

                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            this.toast(data.errors?.file?.[0] || data.message || 'Could not remove that logo.');
                            return;
                        }

                        if (target === 'footer') {
                            this.footerLogo = null;
                        } else {
                            this.logo = null;
                        }

                        this.refreshPreview();
                        this.toast('Logo removed');
                    } catch (error) {
                        this.toast('Could not remove that logo.');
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
