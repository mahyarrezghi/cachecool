<x-app-layout>
    @php($isSpamFolder = $folder === 'spam')
    <x-slot name="title">{{ $isSpamFolder ? 'Spam' : 'Inbox' }} · {{ $site->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">{{ $isSpamFolder ? 'Spam' : 'Inbox' }} · {{ $site->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ $isSpamFolder ? 'Messages the spam detector flagged. They are kept out of your inbox.' : 'Messages sent from your website contact forms.' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($isSpamFolder && $spamCount > 0)
                    <form method="POST" action="{{ route('sites.submissions.destroy-all', $site) }}"
                          onsubmit="return confirm('Delete all spam? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex min-h-[44px] items-center rounded-md border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">Delete all spam</button>
                    </form>
                @endif
                <a href="{{ route('sites.show', $site) }}"
                   class="inline-flex min-h-[44px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Settings</a>
            </div>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-4xl space-y-4 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <nav class="flex gap-1 rounded-lg border border-gray-200 bg-white p-1" aria-label="Folders">
                <a href="{{ route('sites.submissions.index', $site) }}"
                   @if (! $isSpamFolder) aria-current="page" @endif
                   class="inline-flex min-h-[44px] flex-1 items-center justify-between rounded-md px-4 py-2 text-sm font-semibold focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 {{ $isSpamFolder ? 'text-gray-600 hover:bg-gray-50' : 'bg-brand-50 text-brand-700' }}">
                    <span>Inbox</span>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-gray-600 ring-1 ring-gray-200">{{ $inboxCount }}</span>
                </a>
                <a href="{{ route('sites.submissions.index', ['site' => $site, 'folder' => 'spam']) }}"
                   @if ($isSpamFolder) aria-current="page" @endif
                   class="inline-flex min-h-[44px] flex-1 items-center justify-between rounded-md px-4 py-2 text-sm font-semibold focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 {{ $isSpamFolder ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>Spam</span>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-gray-600 ring-1 ring-gray-200">{{ $spamCount }}</span>
                </a>
            </nav>

            <form method="GET" class="flex flex-wrap items-center gap-2">
                @if ($isSpamFolder)
                    <input type="hidden" name="folder" value="spam">
                @endif
                <label for="submission-search" class="sr-only">Search messages</label>
                <input id="submission-search" name="q" type="search" value="{{ $search }}" placeholder="Search sender, text or page"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                <label for="submission-intent" class="sr-only">Filter by message type</label>
                <select id="submission-intent" name="intent" onchange="this.form.submit()"
                        class="min-h-[44px] rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                    <option value="">All types</option>
                    @foreach (\App\Models\FormSubmission::INTENTS as $option)
                        <option value="{{ $option }}" @selected($intent === $option)>{{ \Illuminate\Support\Str::headline($option) }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">Search</x-secondary-button>
                @if ($search !== '' || $intent !== '')
                    <a href="{{ route('sites.submissions.index', $isSpamFolder ? ['site' => $site, 'folder' => 'spam'] : $site) }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                @endif
            </form>

            @forelse ($submissions as $submission)
                @php($replyTo = $submission->contactEmail())
                @php($phoneTo = $submission->contactPhone())
                @php($urgency = match ($submission->urgency) {
                    'now' => ['Urgent', 'bg-red-50 text-red-700'],
                    'soon' => ['Soon', 'bg-amber-50 text-amber-700'],
                    'later' => ['Later', 'bg-gray-100 text-gray-600'],
                    default => null,
                })
                <article class="rounded-lg border border-gray-200 bg-white shadow-xs">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                        <div>
                            <h3 class="flex flex-wrap items-center gap-2 font-semibold text-gray-900">
                                {{ $submission->sender() }}
                                @if (in_array($submission->id, $unreadIds, true))
                                    <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">New</span>
                                @endif
                                @if ($submission->intent)
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">{{ \Illuminate\Support\Str::headline($submission->intent) }}</span>
                                @endif
                                @if ($urgency)
                                    <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $urgency[1] }}">{{ $urgency[0] }}</span>
                                @endif
                                @if ($submission->is_spam)
                                    <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
                                        Spam{{ $submission->spam_score !== null ? ' · '.number_format($submission->spam_score * 100).'%' : '' }}
                                    </span>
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
                                   class="rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Call</a>
                            @endif
                            @if ($replyTo)
                                <a href="mailto:{{ $replyTo }}?subject={{ rawurlencode('Re: '.$site->name) }}"
                                   class="rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Reply</a>
                            @endif
                            <form method="POST" action="{{ route('sites.submissions.spam', [$site, $submission]) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="spam" value="{{ $submission->is_spam ? 0 : 1 }}">
                                <button type="submit" class="rounded text-sm font-medium text-gray-700 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">
                                    {{ $submission->is_spam ? 'Not spam' : 'Mark as spam' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('sites.submissions.destroy', [$site, $submission]) }}"
                                  onsubmit="return confirm('Delete this submission?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded text-sm font-medium text-red-700 underline decoration-red-300 underline-offset-2 hover:text-red-600 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500">Delete</button>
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
                    @if ($isSpamFolder)
                        <h3 class="text-lg font-semibold text-gray-900">No spam</h3>
                        <p class="mt-2 text-sm text-gray-500">Messages the detector flags as spam appear here instead of your inbox.</p>
                    @else
                        <h3 class="text-lg font-semibold text-gray-900">No messages yet</h3>
                        <p class="mt-2 text-sm text-gray-500">When someone submits a form on your website it appears here.</p>
                    @endif
                </div>
            @endforelse

            {{ $submissions->links() }}
        </div>
    </div>
</x-app-layout>
