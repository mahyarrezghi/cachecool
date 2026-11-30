<x-app-layout>
    <x-slot name="title">Inbox · {{ $site->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Inbox · {{ $site->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">Messages sent from your website contact forms.</p>
            </div>
            <a href="{{ route('sites.show', $site) }}"
               class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Settings</a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-4xl space-y-4 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label for="submission-search" class="sr-only">Search messages</label>
                <input id="submission-search" name="q" type="search" value="{{ $search }}" placeholder="Search sender, text or page"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <x-secondary-button type="submit">Search</x-secondary-button>
                @if ($search !== '')
                    <a href="{{ route('sites.submissions.index', $site) }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                @endif
            </form>

            @forelse ($submissions as $submission)
                @php($replyTo = $submission->contactEmail())
                @php($phoneTo = $submission->contactPhone())
                <article class="rounded-lg border border-gray-200 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                        <div>
                            <h3 class="flex flex-wrap items-center gap-2 font-semibold text-gray-900">
                                {{ $submission->sender() }}
                                @if (in_array($submission->id, $unreadIds, true))
                                    <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">New</span>
                                @endif
                                @if (! $replyTo && ! $phoneTo)
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">No contact details</span>
                                @endif
                            </h3>
                            <p class="mt-0.5 text-xs text-gray-500">
                                {{ $submission->created_at->translatedFormat('M j, Y H:i') }} · {{ $submission->page_path }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            @if ($phoneTo)
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phoneTo) }}"
                                   class="rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Call</a>
                            @endif
                            @if ($replyTo)
                                <a href="mailto:{{ $replyTo }}?subject={{ rawurlencode('Re: '.$site->name) }}"
                                   class="rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Reply</a>
                            @endif
                            <form method="POST" action="{{ route('sites.submissions.destroy', [$site, $submission]) }}"
                                  onsubmit="return confirm('Delete this submission?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded text-sm font-medium text-red-700 underline decoration-red-300 underline-offset-2 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">Delete</button>
                            </form>
                        </div>
                    </header>
                    <dl class="divide-y divide-gray-50 px-5 py-3">
                        @foreach ($submission->data as $field => $value)
                            <div class="grid gap-1 py-2 sm:grid-cols-4">
                                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ \Illuminate\Support\Str::headline($field) }}</dt>
                                <dd class="whitespace-pre-line text-sm text-gray-900 sm:col-span-3">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </article>
            @empty
                <div class="rounded-lg border border-dashed border-gray-300 bg-white p-12 text-center">
                    <h3 class="text-lg font-semibold text-gray-900">No messages yet</h3>
                    <p class="mt-2 text-sm text-gray-500">When someone submits a form on your website it appears here.</p>
                </div>
            @endforelse

            {{ $submissions->links() }}
        </div>
    </div>
</x-app-layout>
