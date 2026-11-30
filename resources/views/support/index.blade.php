<x-app-layout>
    <x-slot name="title">Support</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Support</h2>
                <p class="mt-1 text-sm text-gray-500">
                    @if ($site)
                        Tickets for {{ $site->name }}.
                    @else
                        Questions about your account, billing or any of your websites.
                    @endif
                </p>
            </div>
            <a href="{{ route('support.create', $site ? ['site' => $site->uuid] : []) }}"
               class="inline-flex min-h-[44px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                New ticket
            </a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <form method="GET" class="flex flex-wrap items-center gap-2">
                @if ($site)
                    <input type="hidden" name="site" value="{{ $site->uuid }}">
                @endif
                <label for="ticket-search" class="sr-only">Search tickets</label>
                <input id="ticket-search" name="q" type="search" value="{{ $search }}" placeholder="Search subject, message or ticket number"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <label for="ticket-status" class="sr-only">Filter by status</label>
                <select id="ticket-status" name="status"
                        class="min-h-[44px] rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                    <option value="">All statuses</option>
                    @foreach (\App\Models\Ticket::statuses() as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">Filter</x-secondary-button>
                @if ($search !== '' || $status !== '')
                    <a href="{{ route('support.index', $site ? ['site' => $site->uuid] : []) }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                @endif
                @if ($site)
                    <a href="{{ route('support.index') }}" class="rounded text-sm text-gray-600 underline decoration-gray-300 underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">All tickets</a>
                @endif
            </form>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Ticket</th>
                                <th scope="col" class="px-5 py-3 font-medium">Website</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 font-medium">Replies</th>
                                <th scope="col" class="px-5 py-3 font-medium">Last update</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($tickets as $ticket)
                                <tr>
                                    <td class="px-5 py-3">
                                        <div class="flex items-start gap-2">
                                            @if ($ticket->tenant_unread)
                                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand-600" aria-label="Unread"></span>
                                            @endif
                                            <div class="min-w-0">
                                                <a href="{{ route('support.show', $ticket) }}"
                                                   class="rounded font-medium text-gray-900 underline decoration-gray-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                                                    {{ $ticket->subject }}
                                                </a>
                                                <p class="mt-0.5 text-xs text-gray-500">
                                                    {{ $ticket->numberLabel() }}
                                                    @if ($ticket->tenant_unread)
                                                        · <span class="font-medium text-brand-700">New reply</span>
                                                    @endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">
                                        @if ($ticket->site)
                                            {{ $ticket->site->name }}
                                        @else
                                            <span class="text-gray-500">Account</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <x-ticket-status :status="$ticket->status" />
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">{{ $ticket->replies_count }}</td>
                                    <td class="px-5 py-3 text-gray-500">{{ $ticket->updated_at->format('M j, Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-12 text-center">
                                        <h3 class="text-lg font-semibold text-gray-900">No tickets yet</h3>
                                        <p class="mt-1 text-sm text-gray-500">Open a ticket and our team will reply here.</p>
                                        <a href="{{ route('support.create', $site ? ['site' => $site->uuid] : []) }}"
                                           class="mt-4 inline-flex min-h-[44px] items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                                            Open a ticket
                                        </a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $tickets->links() }}
        </div>
    </div>
</x-app-layout>
