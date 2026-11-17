<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Inbox · {{ $site->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">Messages sent from your website contact forms.</p>
            </div>
            <a href="{{ route('sites.show', $site) }}"
               class="inline-flex min-h-[40px] items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Settings</a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-4xl space-y-4 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @forelse ($submissions as $submission)
                <article class="rounded-lg border border-gray-200 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                        <div>
                            <h3 class="font-semibold text-gray-900">{{ $submission->sender() }}</h3>
                            <p class="mt-0.5 text-xs text-gray-500">
                                {{ $submission->created_at->format('M j, Y H:i') }} · {{ $submission->page_path }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('sites.submissions.destroy', [$site, $submission]) }}"
                              onsubmit="return confirm('Delete this submission?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded text-sm font-medium text-red-700 underline decoration-red-300 underline-offset-2 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">Delete</button>
                        </form>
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
