<x-app-layout>
    <x-slot name="title">Activity</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Activity</h2>
                <p class="mt-1 text-sm text-gray-500">Billing, domain and administration actions.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label for="activity-search" class="sr-only">Search actions</label>
                <input id="activity-search" name="q" type="search" value="{{ $search }}" placeholder="Search actions"
                       class="min-h-[44px] w-full max-w-md rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <x-secondary-button type="submit">Search</x-secondary-button>
                @if ($search !== '')
                    <a href="{{ route('admin.activity.index') }}" class="rounded text-sm text-brand-600 underline decoration-brand-300 underline-offset-2">Clear</a>
                @endif
            </form>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Action</th>
                                <th scope="col" class="px-5 py-3 font-medium">Actor</th>
                                <th scope="col" class="px-5 py-3 font-medium">Subject</th>
                                <th scope="col" class="px-5 py-3 font-medium">Details</th>
                                <th scope="col" class="px-5 py-3 font-medium">When</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($logs as $log)
                                <tr>
                                    <td class="px-5 py-3 font-medium text-gray-900">{{ $log->action }}</td>
                                    <td class="px-5 py-3">
                                        <p class="text-gray-900">{{ $log->user?->name ?? 'System' }}</p>
                                        <p class="text-xs text-gray-500">{{ $log->ip }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-600">
                                        {{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '—' }}
                                    </td>
                                    <td class="px-5 py-3 text-gray-500">
                                        @if ($log->metadata)
                                            <code class="block max-w-md break-all text-xs">{{ json_encode($log->metadata, JSON_UNESCAPED_SLASHES) }}</code>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-gray-500">{{ $log->created_at->diffForHumans() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-10 text-center text-gray-500">No activity recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $logs->links() }}
        </div>
    </div>
</x-app-layout>
