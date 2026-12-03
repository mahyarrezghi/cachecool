<x-app-layout>
    <x-slot name="title">Domain orders</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Domain orders</h2>
                <p class="mt-1 text-sm text-gray-500">Paid domain purchases waiting to be registered, and recent order history.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="flex flex-wrap gap-2 text-sm">
                <a href="{{ route('admin.domain-orders.index') }}"
                   class="inline-flex min-h-[44px] items-center rounded-md px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $status === '' ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">All</a>
                @foreach (\App\Models\DomainOrder::statuses() as $key => $label)
                    <a href="{{ route('admin.domain-orders.index', ['status' => $key]) }}"
                       class="inline-flex min-h-[44px] items-center rounded-md px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $status === $key ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">{{ $label }}</a>
                @endforeach
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Domain</th>
                                <th scope="col" class="px-5 py-3 font-medium">Customer</th>
                                <th scope="col" class="px-5 py-3 font-medium">Website</th>
                                <th scope="col" class="px-5 py-3 font-medium">Customer pays</th>
                                <th scope="col" class="px-5 py-3 font-medium">Njalla cost</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($orders as $order)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $order->domain }}</p>
                                        <p class="mt-0.5 text-xs text-gray-500">{{ $order->number }} &middot; {{ $order->created_at->translatedFormat('M j, Y') }}</p>
                                        @if ($order->isRenewal())
                                            <p class="mt-0.5 text-xs text-gray-500">Renewal of {{ $order->renewalOf?->number ?? 'previous order' }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <p class="text-gray-900">{{ $order->user?->name ?? 'Deleted account' }}</p>
                                        <p class="text-xs text-gray-500">{{ $order->user?->email }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">{{ $order->site?->name ?? '—' }}</td>
                                    <td class="px-5 py-3 text-gray-700">{{ $order->formattedPrice() }}</td>
                                    <td class="px-5 py-3 text-gray-700">{{ $order->formattedCost() }}</td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium
                                            {{ $order->isPaid() ? 'bg-amber-50 text-amber-700' : ($order->isCompleted() ? 'bg-green-50 text-green-700' : ($order->isCancelled() ? 'bg-gray-100 text-gray-600' : 'bg-brand-50 text-brand-700')) }}">
                                            {{ $order->statusLabel() }}
                                        </span>
                                        @if ($order->paid_at)
                                            <p class="mt-1 text-xs text-gray-500">Paid {{ $order->paid_at->translatedFormat('M j, Y') }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            @if ($order->invoice)
                                                <a href="{{ route('billing.invoices.show', $order->invoice) }}" target="_blank"
                                                   class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Invoice</a>
                                            @endif

                                            @if ($order->isPaid())
                                                <form method="POST" action="{{ route('admin.domain-orders.complete', $order) }}">
                                                    @csrf
                                                    <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md bg-brand-600 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">{{ $order->isRenewal() ? 'Mark renewed' : 'Mark registered' }}</button>
                                                </form>
                                            @endif

                                            @if (! $order->isCompleted() && ! $order->isCancelled())
                                                <form method="POST" action="{{ route('admin.domain-orders.cancel', $order) }}" onsubmit="return confirm('Cancel this domain order?');">
                                                    @csrf
                                                    <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-red-200 px-2.5 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">Cancel</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-10 text-center text-gray-500">No domain orders yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-4">{{ $orders->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
