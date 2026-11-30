<x-app-layout>
    <x-slot name="title">Discount codes</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-gray-800">Discount codes</h2>
                    <p class="mt-1 text-sm text-gray-500">Codes customers can apply to a plan invoice at checkout.</p>
                </div>
                <a href="{{ route('admin.discounts.create') }}"
                   class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    New code
                </a>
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

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                @if ($discounts->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-gray-500">No discount codes yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th scope="col" class="px-5 py-3 font-medium">Code</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Discount</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Uses</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Saved</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Valid</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                    <th scope="col" class="px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($discounts as $discount)
                                    @php
                                        $remaining = $discount->remainingUses();
                                        $expired = $discount->expires_at && $discount->expires_at->isPast();
                                        $scheduled = $discount->starts_at && $discount->starts_at->isFuture();
                                        $exhausted = $remaining !== null && $remaining < 1;
                                    @endphp
                                    <tr>
                                        <td class="px-5 py-3">
                                            <p class="font-mono font-medium text-gray-900">{{ $discount->code }}</p>
                                            @if ($discount->description)
                                                <p class="mt-0.5 text-xs text-gray-500">{{ $discount->description }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $discount->label() }}</td>
                                        <td class="px-5 py-3 text-gray-700">
                                            {{ $discount->redemptions_count }}{{ $discount->max_redemptions ? ' / '.$discount->max_redemptions : '' }}
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">
                                            {{ \App\Support\Format::money((int) $discount->redemptions_sum_amount_cents, $discount->currency) }}
                                        </td>
                                        <td class="px-5 py-3 text-gray-500">
                                            @if ($discount->starts_at || $discount->expires_at)
                                                {{ $discount->starts_at?->format('M j, Y') ?? 'Now' }}
                                                &ndash;
                                                {{ $discount->expires_at?->format('M j, Y') ?? 'No end' }}
                                            @else
                                                Always
                                            @endif
                                        </td>
                                        <td class="px-5 py-3">
                                            <div class="flex flex-wrap gap-1">
                                                @if (! $discount->is_active)
                                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Hidden</span>
                                                @elseif ($expired)
                                                    <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">Expired</span>
                                                @elseif ($scheduled)
                                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">Scheduled</span>
                                                @elseif ($exhausted)
                                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Used up</span>
                                                @else
                                                    <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                                                @endif
                                                @unless ($discount->once_per_user)
                                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Repeatable</span>
                                                @endunless
                                            </div>
                                        </td>
                                        <td class="px-5 py-3 text-right">
                                            <div class="flex justify-end gap-2">
                                                <a href="{{ route('admin.discounts.edit', $discount) }}"
                                                   class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit</a>
                                                @if ($discount->redemptions_count === 0 && $discount->invoices_count === 0)
                                                    <form method="POST" action="{{ route('admin.discounts.destroy', $discount) }}"
                                                          onsubmit="return confirm('Delete the {{ addslashes($discount->code) }} code?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                                class="inline-flex min-h-[32px] items-center rounded-md border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">Delete</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($discounts->hasPages())
                        <div class="border-t border-gray-100 px-5 py-4">{{ $discounts->links() }}</div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
