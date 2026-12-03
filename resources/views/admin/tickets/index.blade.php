<x-app-layout>
    <x-slot name="title">Support tickets</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Support tickets</h2>
                <p class="mt-1 text-sm text-gray-500">Every ticket from every account, with website and owner context.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label for="ticket-search" class="sr-only">Search tickets</label>
                <input id="ticket-search" name="q" type="search" value="{{ $search }}" placeholder="Search subject, message, number, owner or website"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                <label for="ticket-status" class="sr-only">Filter by status</label>
                <select id="ticket-status" name="status"
                        class="min-h-[44px] rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                    <option value="">All statuses</option>
                    @foreach (\App\Models\Ticket::statuses() as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">Filter</x-secondary-button>
                @if ($search !== '' || $status !== '')
                    <a href="{{ route('admin.tickets.index') }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Clear</a>
                @endif
            </form>

            <form method="POST" action="{{ route('admin.tickets.bulk') }}" onsubmit="return confirm('Apply this action to the selected tickets?')">
                @csrf

                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <label for="bulk-action" class="sr-only">Bulk action</label>
                    <select id="bulk-action" name="action" required
                            class="min-h-[44px] rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                        <option value="close">Close</option>
                        <option value="waiting">Reopen (waiting)</option>
                        <option value="in_progress">Mark in progress</option>
                        <option value="delete">Delete</option>
                    </select>
                    <x-secondary-button type="submit">Apply to selected</x-secondary-button>
                </div>

                <x-input-error :messages="$errors->get('ids')" class="mb-3" />
                <x-input-error :messages="$errors->get('ids.*')" class="mb-3" />

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th scope="col" class="px-5 py-3">
                                        <span class="sr-only">Select</span>
                                    </th>
                                    <th scope="col" class="px-5 py-3 font-medium">Ticket</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Website / owner</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Replies</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Last update</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($tickets as $ticket)
                                    <tr>
                                        <td class="px-5 py-3">
                                            <input type="checkbox" name="ids[]" value="{{ $ticket->id }}"
                                                   aria-label="Select ticket {{ $ticket->numberLabel() }}"
                                                   class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                                        </td>
                                        <td class="px-5 py-3">
                                            <div class="flex items-start gap-2">
                                                @if ($ticket->admin_unread)
                                                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand-600" aria-label="Unread"></span>
                                                @endif
                                                <div class="min-w-0">
                                                    <a href="{{ route('admin.tickets.show', $ticket) }}"
                                                       class="rounded font-medium text-gray-900 underline decoration-gray-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">
                                                        {{ $ticket->subject }}
                                                    </a>
                                                    <p class="mt-0.5 text-xs text-gray-500">
                                                        {{ $ticket->numberLabel() }}
                                                        @if ($ticket->admin_unread)
                                                            · <span class="font-medium text-brand-700">Needs reply</span>
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-5 py-3">
                                            <p class="text-gray-900">{{ $ticket->site?->name ?? 'Account' }}</p>
                                            <p class="text-xs text-gray-500">
                                                {{ $ticket->user?->name ?? 'Deleted user' }}
                                                @if ($ticket->user?->email)
                                                    · {{ $ticket->user->email }}
                                                @endif
                                            </p>
                                        </td>
                                        <td class="px-5 py-3">
                                            <x-ticket-status :status="$ticket->status" />
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $ticket->replies_count }}</td>
                                        <td class="px-5 py-3 text-gray-500">{{ $ticket->updated_at->translatedFormat('M j, Y H:i') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-5 py-12 text-center text-gray-500">No tickets found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>

            {{ $tickets->links() }}
        </div>
    </div>
</x-app-layout>
