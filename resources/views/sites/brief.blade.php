<x-app-layout>
    <x-slot name="title">Website questions</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('sites.show', $site) }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; {{ $site->name }}</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">Website questions</h2>
                <p class="mt-1 text-sm text-gray-500">Answer these once and we write the copy for every page. A sentence or two per answer gives the assistant enough to write specific copy, and the more context you add the less template text you will need to replace later.</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('sites.editor', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit content</a>
                <a href="{{ route('sites.copy.show', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Copy assistant</a>
            </div>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if (! $aiEnabled)
                <div role="status" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    The copy assistant is switched off right now. You can still save your answers and write the site yourself.
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">What we'll write</h3>
                    <p class="mt-1 text-sm text-gray-500">The assistant fills the text on these pages. Images, links, prices and navigation are left alone.</p>
                </div>
                <ul class="divide-y divide-gray-100 px-5 py-3">
                    @foreach ($outline as $entry)
                        <li class="py-2 text-sm">
                            <span class="font-medium text-gray-900">{{ $entry['title'] }}</span>
                            <span class="ml-1 text-xs text-gray-500">{{ $entry['path'] }}</span>
                            @if (! empty($entry['sections']))
                                <span class="mt-0.5 block text-xs text-gray-500">{{ implode(' · ', $entry['sections']) }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            <form method="POST" action="{{ route('sites.brief.update', $site) }}" class="space-y-6">
                @csrf
                @method('PUT')

                @foreach ($groups as $group)
                    <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                        <div class="border-b border-gray-100 px-5 py-4">
                            <h3 class="font-semibold text-gray-900">{{ $group['label'] }}</h3>
                            @if (! empty($group['intro']))
                                <p class="mt-1 text-sm text-gray-500">{{ $group['intro'] }}</p>
                            @endif
                        </div>

                        <div class="space-y-5 px-5 py-5">
                            @foreach ($group['questions'] as $question)
                                @php
                                    $key = $question['key'];
                                    $id = 'q-'.str_replace('_', '-', $key);
                                    $value = old($key, $question['value'] ?? '');
                                    $required = (bool) ($question['required'] ?? false);
                                @endphp

                                <div>
                                    <x-input-label :for="$id" :value="$question['label'].($required ? ' *' : '')" />

                                    @if (($question['type'] ?? 'text') === 'textarea')
                                        <textarea id="{{ $id }}" name="{{ $key }}" rows="4" maxlength="{{ (int) ($question['max'] ?? 5000) }}"
                                                  class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500"
                                                  placeholder="{{ $question['placeholder'] ?? '' }}">{{ $value }}</textarea>
                                    @elseif (($question['type'] ?? 'text') === 'select')
                                        <select id="{{ $id }}" name="{{ $key }}"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                            <option value="">Choose…</option>
                                            @foreach ((array) ($question['options'] ?? []) as $option)
                                                <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <x-text-input id="{{ $id }}" :name="$key"
                                                      :type="($question['type'] ?? 'text') === 'email' ? 'email' : 'text'"
                                                      class="mt-1 block w-full"
                                                      maxlength="{{ (int) ($question['max'] ?? 255) }}"
                                                      :value="$value"
                                                      :placeholder="$question['placeholder'] ?? ''" />
                                    @endif

                                    @if (! empty($question['hint']))
                                        <p class="mt-1 text-xs text-gray-500">{{ $question['hint'] }}</p>
                                    @endif

                                    <x-input-error :messages="$errors->get($key)" class="mt-2" />
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="rounded-lg border border-gray-200 bg-white px-5 py-5 shadow-xs">
                    <p class="text-xs text-gray-500">
                        Short answers still work, but names, services, places and what makes you different are what
                        make the copy sound like your business. Your answers are only used to write your own website.
                        Keeping them up to date keeps future copy changes accurate.
                    </p>

                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <x-primary-button>Save answers</x-primary-button>
                        @if ($aiEnabled)
                            <button type="submit" name="_generate" value="1"
                                    class="inline-flex min-h-[44px] items-center justify-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-gray-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                {{ $complete ? 'Save and rewrite the site' : 'Save and write my site' }}
                            </button>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
