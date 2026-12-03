<x-app-layout>
    <x-slot name="title">Copy assistant</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('sites.show', $site) }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; {{ $site->name }}</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">Copy assistant</h2>
                <p class="mt-1 text-sm text-gray-500">Write the website from your answers, or rewrite it when something changes. More detail in your answers means more specific copy and fewer template placeholders.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('sites.brief.edit', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit answers</a>
                <a href="{{ route('sites.editor', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit content</a>
            </div>
        </div>
    </x-slot>

    @php
        $status = $generation?->status;
        $fields = 0;
        $lists = 0;
        $seo = 0;

        foreach ((array) ($generation?->generated['pages'] ?? []) as $page) {
            $fields += count((array) ($page['fields'] ?? []));
            $lists += count((array) ($page['lists'] ?? []));
        }

        $seo = count((array) ($generation?->generated['seo'] ?? []));
        $kept = (array) ($generation?->generated['kept'] ?? []);
        $keptPages = (array) ($kept['pages'] ?? []);
        $keptCount = (int) ($kept['count'] ?? 0);
    @endphp

    <div class="py-10"
         @if ($generation?->isRunning()) x-data="copyProgress(@js(route('sites.copy.status', $site)))" x-init="poll()" @endif>
        <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            @if (! $aiEnabled)
                <div role="status" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    The copy assistant is switched off right now. You can still edit your pages by hand.
                </div>
            @endif

            @if (! $complete)
                <div role="status" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Answer the website questions first, then the assistant knows what to write.
                    <a href="{{ route('sites.brief.edit', $site) }}" class="font-medium underline decoration-amber-300 underline-offset-2 hover:text-amber-900">Open the questions</a>.
                </div>
            @endif

            @if ($generation && in_array($status, [\App\Models\SiteCopyGeneration::STATUS_QUEUED, \App\Models\SiteCopyGeneration::STATUS_RUNNING], true))
                <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-900">Writing your website</h3>
                        <p class="mt-1 text-sm text-gray-500">This usually takes under a minute. You can leave this page open.</p>
                    </div>
                    <div class="space-y-3 px-5 py-5">
                        <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100">
                            <div class="h-full rounded-full bg-brand-600 transition-all duration-500"
                                 style="width: {{ $generation->total_pages > 0 ? min(100, (int) round($generation->current_page / $generation->total_pages * 100)) : 5 }}%"></div>
                        </div>
                        <p class="text-sm text-gray-600" x-text="message">
                            Page {{ (int) $generation->current_page }} of {{ (int) $generation->total_pages }}
                        </p>
                    </div>
                </div>
            @endif

            @if ($status === \App\Models\SiteCopyGeneration::STATUS_FAILED)
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700">
                    <p class="font-semibold">The copy assistant could not finish.</p>
                    <p class="mt-1">{{ $generation->error ?: 'Try again in a moment.' }}</p>
                    <p class="mt-2 text-xs">Your pages were not changed.</p>
                </div>
            @endif

            @if ($status === \App\Models\SiteCopyGeneration::STATUS_APPLIED)
                <div class="rounded-lg border border-green-200 bg-green-50 px-5 py-4 text-sm text-green-800">
                    <p class="font-semibold">Your website copy is ready.</p>
                    <p class="mt-1">
                        Updated {{ $fields + $lists }} {{ \Illuminate\Support\Str::plural('section', $fields + $lists) }}
                        across {{ count((array) ($generation->generated['pages'] ?? [])) }} {{ \Illuminate\Support\Str::plural('page', count((array) ($generation->generated['pages'] ?? []))) }}{{ $seo > 0 ? ', plus page titles and descriptions' : '' }}.
                        Changed {{ $generation->applied_at?->diffForHumans() }}.
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <a href="{{ route('sites.editor', $site) }}"
                           class="inline-flex min-h-[44px] items-center rounded-md bg-green-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-green-600 focus-visible:ring-offset-2">
                            Review the pages
                        </a>
                        @if ($generation->canUndo())
                            <form method="POST" action="{{ route('sites.copy.undo', $site) }}"
                                  onsubmit="return confirm('Restore the copy from before this update?')">
                                @csrf
                                <button type="submit"
                                        class="inline-flex min-h-[44px] items-center rounded-md border border-green-300 bg-white px-3 py-1.5 text-xs font-semibold text-green-800 hover:bg-green-100 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-green-600 focus-visible:ring-offset-2">
                                    Undo this update
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            @if ($status === \App\Models\SiteCopyGeneration::STATUS_UNDONE)
                <div role="status" class="rounded-md border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                    The last copy update was undone {{ $generation->undone_at?->diffForHumans() }}.
                </div>
            @endif

            @if ($status === \App\Models\SiteCopyGeneration::STATUS_APPLIED && $keptCount > 0)
                <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-900">Template text left in place</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            {{ $keptCount }} {{ \Illuminate\Support\Str::plural('section', $keptCount) }} still use the
                            template’s sample wording. Edit any that do not fit your business.
                        </p>
                    </div>
                    <ul class="divide-y divide-gray-100 px-5 py-2">
                        @foreach ($keptPages as $keptPage)
                            <li class="py-3 text-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-medium text-gray-900">{{ $keptPage['title'] ?? $keptPage['path'] }}</span>
                                    <span class="text-xs text-gray-500">
                                        {{ count((array) ($keptPage['labels'] ?? [])) }}
                                        {{ \Illuminate\Support\Str::plural('section', count((array) ($keptPage['labels'] ?? []))) }}
                                    </span>
                                </div>
                                @if (! empty($keptPage['labels']))
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-xs font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Show sections</summary>
                                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-xs text-gray-500">
                                            @foreach ((array) $keptPage['labels'] as $label)
                                                <li>{{ $label }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="border-t border-gray-100 px-5 py-3">
                        <a href="{{ route('sites.editor', $site) }}"
                           class="text-xs font-semibold text-gray-700 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            Edit these sections
                        </a>
                    </div>
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">{{ $status ? 'Rewrite the copy' : 'Write the copy' }}</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        Text on every page is written from your answers. Images, links, prices and navigation stay as they are.
                    </p>
                </div>

                <form method="POST" action="{{ route('sites.copy.generate', $site) }}" class="space-y-4 px-5 py-5">
                    @csrf

                    @if ($status)
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-medium text-gray-900">What should change?</legend>
                            <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
                                <input type="radio" name="mode" value="safe" checked
                                       class="mt-0.5 border-gray-300 text-brand-600 focus:ring-brand-500">
                                <span>
                                    <span class="block text-sm font-medium text-gray-900">Keep my edits</span>
                                    <span class="mt-0.5 block text-xs text-gray-500">Replaces template placeholder text and earlier assistant copy. Anything you edited by hand stays.</span>
                                </span>
                            </label>
                            <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
                                <input type="radio" name="mode" value="all"
                                       class="mt-0.5 border-gray-300 text-brand-600 focus:ring-brand-500">
                                <span>
                                    <span class="block text-sm font-medium text-gray-900">Rewrite everything</span>
                                    <span class="mt-0.5 block text-xs text-gray-500">Overwrites all text, including your hand edits. You can undo it afterwards.</span>
                                </span>
                            </label>
                        </fieldset>
                    @endif

                    <div class="pt-1">
                        <x-primary-button :disabled="! $aiEnabled || ! $complete || $generation?->isRunning()">
                            {{ $status ? 'Rewrite the copy' : 'Write my website copy' }}
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function copyProgress(url) {
                return {
                    message: 'Starting…',
                    timer: null,
                    poll() {
                        this.check();
                        this.timer = setInterval(() => this.check(), 2000);
                    },
                    async check() {
                        try {
                            const response = await fetch(url, {
                                headers: { Accept: 'application/json' },
                                credentials: 'same-origin',
                            });

                            if (! response.ok) {
                                return;
                            }

                            const data = await response.json();

                            this.message = data.total > 0
                                ? `Page ${data.current} of ${data.total}`
                                : 'Starting…';

                            if (! data.running) {
                                clearInterval(this.timer);
                                window.location.reload();
                            }
                        } catch (error) {
                            // Keep polling; a dropped request is not a failed generation.
                        }
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
