<x-app-layout>
    <x-slot name="title">{{ $ticket->subject }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <a href="{{ route('admin.tickets.index') }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; Tickets</a>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">{{ $ticket->subject }}</h2>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-500">
                    <span>{{ $ticket->numberLabel() }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ $ticket->created_at->translatedFormat('M j, Y H:i') }}</span>
                </p>
            </div>
            <x-ticket-status :status="$ticket->status" />
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-4xl space-y-4 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->has('message'))
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first('message') }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <dl class="grid gap-4 px-5 py-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Owner</dt>
                        <dd class="mt-1 font-medium text-gray-900">{{ $ticket->user?->name ?? 'Deleted user' }}</dd>
                        @if ($ticket->user?->email)
                            <dd class="text-xs text-gray-500">{{ $ticket->user->email }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Website</dt>
                        <dd class="mt-1 font-medium text-gray-900">
                            @if ($ticket->site)
                                <a href="{{ route('sites.show', $ticket->site) }}" class="rounded underline decoration-gray-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">{{ $ticket->site->name }}</a>
                            @else
                                Account / billing
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Last update</dt>
                        <dd class="mt-1 font-medium text-gray-900">{{ $ticket->updated_at->translatedFormat('M j, Y H:i') }}</dd>
                    </div>
                </dl>
            </div>

            <article class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3">
                    <div>
                        <p class="font-semibold text-gray-900">{{ $ticket->user?->name ?? 'Deleted user' }}</p>
                        <p class="text-xs text-gray-500">{{ $ticket->created_at->translatedFormat('M j, Y H:i') }}</p>
                    </div>
                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-600">Customer</span>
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
                            {{ $reply->author_type === \App\Models\TicketReply::AUTHOR_ADMIN ? 'Support team' : 'Customer' }}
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
                    This ticket is closed. Reopen it to reply.
                </div>
            @else
                <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-900">Reply as support</h3>
                    </div>
                    <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-4 px-5 py-5">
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

                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="in_progress" value="1"
                                   class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                            Keep in progress (answer sent, work not finished)
                        </label>

                        <x-primary-button>Send reply</x-primary-button>
                    </form>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                @if ($ticket->isClosed())
                    <form method="POST" action="{{ route('admin.tickets.status', $ticket) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="waiting">
                        <x-secondary-button type="submit">Reopen ticket</x-secondary-button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.tickets.status', $ticket) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $ticket->status === \App\Models\Ticket::STATUS_IN_PROGRESS ? \App\Models\Ticket::STATUS_ANSWERED : \App\Models\Ticket::STATUS_IN_PROGRESS }}">
                        <x-secondary-button type="submit">
                            {{ $ticket->status === \App\Models\Ticket::STATUS_IN_PROGRESS ? 'Mark answered' : 'Mark in progress' }}
                        </x-secondary-button>
                    </form>
                    <form method="POST" action="{{ route('admin.tickets.status', $ticket) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="closed">
                        <x-secondary-button type="submit">Close ticket</x-secondary-button>
                    </form>
                    <form method="POST" action="{{ route('admin.tickets.destroy', $ticket) }}" onsubmit="return confirm('Delete this ticket and its attachments?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex min-h-[38px] items-center justify-center rounded-md border border-red-200 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500">
                            Delete
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
