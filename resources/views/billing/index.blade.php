<x-app-layout>
    <x-slot name="title">Billing</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Billing</h2>
            <p class="mt-1 text-sm text-gray-500">Your plan, usage and invoices.</p>
        </div>
    </x-slot>

    @php
        $status = $subscription?->status ?? 'active';
        $inGrace = $subscription?->ends_at
            && $subscription->ends_at->isPast()
            && $subscription->ends_at->copy()->addDays($graceDays)->isFuture();
        $pastGrace = $subscription?->ends_at && $subscription->ends_at->isPast() && ! $inGrace;
        $expired = $status === 'expired' || $pastGrace;
        $needsAttention = $inGrace || $expired || $subscription?->cancel_at_period_end;
    @endphp

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            @if ($needsAttention)
                <div role="status" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    @if ($expired)
                        Your plan has expired. Websites beyond the free limit and custom domains are offline until you renew.
                    @elseif ($inGrace)
                        Your plan ended on {{ $subscription->ends_at->format('M j, Y') }}. Renew within
                        {{ max(0, (int) ceil(now()->diffInDays($subscription->ends_at->copy()->addDays($graceDays), false))) }}
                        days to avoid falling back to the free plan.
                    @else
                        Your plan will not renew. Access continues until {{ $subscription?->ends_at?->format('M j, Y') }}.
                    @endif
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="rounded-lg border border-gray-200 bg-white px-5 py-5 shadow-sm lg:col-span-2">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs uppercase tracking-wide text-gray-500">Current plan</p>
                            <h3 class="mt-1 text-lg font-semibold text-gray-900">{{ $plan?->name ?? 'Unlimited' }}</h3>
                            <p class="mt-1 text-sm text-gray-500">
                                {{ $plan?->formattedPriceFor($subscription?->interval ?? 'month') ?? 'Billing is not configured' }}
                                @if ($subscription?->ends_at)
                                    &middot; {{ $subscription->intervalLabel() }}
                                    &middot; renews {{ $subscription->ends_at->format('M j, Y') }}
                                @endif
                            </p>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-xs font-medium
                            {{ $expired ? 'bg-red-50 text-red-700' : ($inGrace ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700') }}">
                            {{ $expired ? 'Expired' : ($inGrace ? 'Grace period' : 'Active') }}
                        </span>
                    </div>

                    <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-md bg-gray-50 px-4 py-3">
                            <dt class="text-xs uppercase tracking-wide text-gray-500">Websites</dt>
                            <dd class="mt-1 font-medium text-gray-900">
                                {{ $usage['used'] }} / {{ $usage['max'] ?? '∞' }}
                            </dd>
                        </div>
                        <div class="rounded-md bg-gray-50 px-4 py-3">
                            <dt class="text-xs uppercase tracking-wide text-gray-500">Custom domains</dt>
                            <dd class="mt-1 font-medium text-gray-900">
                                {{ $plan?->custom_domain ? 'Included' : 'Not included' }}
                            </dd>
                        </div>
                        <div class="rounded-md bg-gray-50 px-4 py-3">
                            <dt class="text-xs uppercase tracking-wide text-gray-500">Website storage</dt>
                            <dd class="mt-1 font-medium text-gray-900">
                                {{ \App\Support\Format::fileSize($storageUsage['used']) }}
                                / {{ $storageUsage['max'] === null ? '∞' : \App\Support\Format::fileSize($storageUsage['max']) }}
                            </dd>
                        </div>
                        <div class="rounded-md bg-gray-50 px-4 py-3">
                            <dt class="text-xs uppercase tracking-wide text-gray-500">Ticket storage</dt>
                            <dd class="mt-1 font-medium text-gray-900">
                                {{ \App\Support\Format::fileSize($ticketStorageUsage['used']) }}
                                / {{ $ticketStorageUsage['max'] === null ? '∞' : \App\Support\Format::fileSize($ticketStorageUsage['max']) }}
                            </dd>
                        </div>
                    </dl>

                    @if ($subscription?->ends_at)
                        <div class="mt-5">
                            @if ($subscription->cancel_at_period_end)
                                <form method="POST" action="{{ route('billing.resume') }}">
                                    @csrf
                                    <x-secondary-button type="submit">Keep my plan</x-secondary-button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('billing.cancel') }}">
                                    @csrf
                                    <x-secondary-button type="submit">Cancel at period end</x-secondary-button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="rounded-lg border border-gray-200 bg-white px-5 py-5 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Need to pay?</p>
                    @if ($billingDetailsRequired)
                        <div role="note" class="mt-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            Add your billing details to pay with our card or crypto gateways.
                            <a href="{{ route('billing.details.edit') }}"
                               class="font-medium underline underline-offset-2 hover:text-amber-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500">Add billing details</a>
                        </div>
                    @endif
                    @if ($pendingInvoice)
                        <p class="mt-2 text-sm text-gray-700">
                            Invoice <span class="font-medium">{{ $pendingInvoice->number }}</span>
                            for <span class="font-medium">{{ $pendingInvoice->formattedAmount() }}</span>
                            ({{ $pendingInvoice->description() }}) is awaiting payment.
                        </p>
                        @if ($hasGatewayMethods)
                            <a href="{{ route('billing.checkout.show', $pendingInvoice) }}"
                               class="mt-3 inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Continue to payment</a>
                        @endif
                        @if ($manualEnabled && $instructions)
                            <div class="mt-3 whitespace-pre-line rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ $instructions }}</div>
                        @elseif ($manualEnabled)
                            <p class="mt-2 text-sm text-gray-500">Contact us for payment instructions.</p>
                        @elseif ($paymentMethods === [])
                            <p class="mt-2 text-sm text-gray-500">No payment methods are available. Please contact support.</p>
                        @endif
                        <a href="{{ route('billing.invoices.show', $pendingInvoice) }}"
                           class="mt-3 inline-block rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">View invoice</a>
                    @else
                        <p class="mt-2 text-sm text-gray-500">
                            @if ($paymentMethods === [])
                                No payment methods are available right now. Please contact support.
                            @else
                                Choose a plan below to continue to payment. Your plan activates once payment is confirmed.
                            @endif
                        </p>
                    @endif
                </div>
            </div>

            <div>
                <h3 class="mb-3 text-lg font-semibold text-gray-900">Plans</h3>
                @include('billing._plans', ['currentPlan' => $plan])
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Invoices</h3>
                </div>
                @if ($invoices->isEmpty())
                    <p class="px-5 py-6 text-sm text-gray-500">No invoices yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th scope="col" class="px-5 py-3 font-medium">Invoice</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Description</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Amount</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Date</th>
                                    <th scope="col" class="px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($invoices as $invoice)
                                    <tr>
                                        <td class="px-5 py-3 font-medium text-gray-900">{{ $invoice->number }}</td>
                                        <td class="px-5 py-3 text-gray-700">
                                            {{ $invoice->description() }}
                                            <span class="block text-xs text-gray-500">{{ $invoice->intervalLabel() }}</span>
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $invoice->formattedAmount() }}</td>
                                        <td class="px-5 py-3">
                                            <span class="rounded-full px-2 py-0.5 text-xs font-medium
                                                {{ $invoice->status === 'paid' ? 'bg-green-50 text-green-700' : ($invoice->status === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                                                {{ ucfirst($invoice->status) }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3 text-gray-500">{{ $invoice->created_at->format('M j, Y') }}</td>
                                        <td class="px-5 py-3 text-right">
                                            <a href="{{ route('billing.invoices.show', $invoice) }}"
                                               class="rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">View</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($invoices->hasPages())
                        <div class="border-t border-gray-100 px-5 py-4">
                            {{ $invoices->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
