<x-app-layout>
    <x-slot name="title">{{ $ticket->subject }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <a href="{{ route('support.index') }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; Support</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">{{ $ticket->subject }}</h2>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-500">
                    <span>{{ $ticket->numberLabel() }}</span>
                    <span aria-hidden="true">·</span>
                    <span>
                        @if ($ticket->site)
                            {{ $ticket->site->name }}
                        @else
                            Account
                        @endif
                    </span>
                    <span aria-hidden="true">·</span>
                    <span>Opened {{ $ticket->created_at->translatedFormat('M j, Y H:i') }}</span>
                </p>
            </div>
            <x-ticket-status :status="$ticket->status" />
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl space-y-4 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->has('message'))
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first('message') }}
                </div>
            @endif

            <article class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3">
                    <div>
                        <p class="font-semibold text-gray-900">{{ $ticket->user?->name ?? 'Deleted user' }}</p>
                        <p class="text-xs text-gray-500">{{ $ticket->created_at->translatedFormat('M j, Y H:i') }}</p>
                    </div>
                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-600">You</span>
                </header>
                <div class="px-5 py-4">
                    <p class="whitespace-pre-line text-sm text-gray-900">{{ $ticket->message }}</p>
                    @include('support._attachments', ['attachments' => $ticket->attachments->whereNull('reply_id')])
                </div>
            </article>

            @foreach ($ticket->replies as $reply)
                <article class="rounded-lg border border-gray-200 bg-white shadow-xs">
                    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3">
                        <div>
                            <p class="font-semibold text-gray-900">{{ $reply->authorName() }}</p>
                            <p class="text-xs text-gray-500">{{ $reply->created_at->translatedFormat('M j, Y H:i') }}</p>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $reply->author_type === \App\Models\TicketReply::AUTHOR_ADMIN ? 'bg-brand-50 text-brand-700' : 'bg-gray-100 text-gray-600' }}">
                            {{ $reply->author_type === \App\Models\TicketReply::AUTHOR_ADMIN ? 'Support team' : 'You' }}
                        </span>
                    </header>
                    <div class="px-5 py-4">
                        @if (trim($reply->message) !== '')
                            <p class="whitespace-pre-line text-sm text-gray-900">{{ $reply->message }}</p>
                        @endif
                        @include('support._attachments', ['attachments' => $reply->attachments])
                    </div>
                </article>
            @endforeach

            @if ($ticket->isClosed())
                <div role="status" class="rounded-lg border border-gray-200 bg-gray-50 px-5 py-4 text-sm text-gray-600">
                    This ticket is closed. Open a new ticket if you need more help.
                </div>
            @else
                <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-900">Add a reply</h3>
                    </div>
                    <form method="POST" action="{{ route('support.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-4 px-5 py-5">
                        @csrf

                        <div>
                            <label for="message" class="sr-only">Reply</label>
                            <textarea id="message" name="message" rows="5" maxlength="20000"
                                      class="block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500"
                                      placeholder="Write a reply">{{ old('message') }}</textarea>
                            <x-input-error :messages="$errors->get('message')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="attachments" value="Attachments" />
                            <input id="attachments" name="attachments[]" type="file" multiple
                                   accept=".jpg,.jpeg,.png,.gif,.webp,.zip,.rar"
                                   class="mt-1 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                            <p class="mt-1 text-xs text-gray-500">Up to 5 files, 8 MB each. Images or zip/rar archives.</p>
                            <x-input-error :messages="$errors->get('attachments')" class="mt-2" />
                            <x-input-error :messages="$errors->get('attachments.*')" class="mt-2" />
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <x-primary-button>Send reply</x-primary-button>
                        </div>
                    </form>
                </div>

                <form method="POST" action="{{ route('support.close', $ticket) }}" onsubmit="return confirm('Close this ticket?')">
                    @csrf
                    <x-secondary-button type="submit">Close ticket</x-secondary-button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
