<x-app-layout>
    <x-slot name="title">Billing</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Billing</h2>
                <p class="mt-1 text-sm text-gray-500">Record payments, extend plans and manage invoices.</p>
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

            <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Record a payment</h3>
                    <p class="mt-1 text-sm text-gray-500">Creates a paid invoice and activates or extends the plan.</p>
                </div>
                <form method="POST" action="{{ route('admin.billing.payments.store') }}"
                      class="grid gap-4 px-5 py-5 sm:grid-cols-2 lg:grid-cols-3">
                    @csrf

                    <div class="lg:col-span-2">
                        <x-input-label for="user_id" value="Customer" />
                        <select id="user_id" name="user_id" required
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <option value="">Select a customer…</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected(old('user_id') == $user->id)>
                                    {{ $user->name }} — {{ $user->email }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('user_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="plan_id" value="Plan" />
                        <select id="plan_id" name="plan_id" required
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>
                                    {{ $plan->name }} — {{ $plan->formattedPriceFor($plan->defaultInterval()) }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('plan_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="interval" value="Billing interval" />
                        <select id="interval" name="interval"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <option value="month" @selected(old('interval', 'month') === 'month')>Monthly</option>
                            <option value="year" @selected(old('interval') === 'year')>Yearly</option>
                        </select>
                        <x-input-error :messages="$errors->get('interval')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="amount" value="Subtotal before tax ({{ \App\Support\Format::currency() }}, blank = interval price)" />
                        <x-text-input id="amount" name="amount" type="number" step="0.01" min="0" class="mt-1 block w-full" :value="old('amount')" />
                        <x-input-error :messages="$errors->get('amount')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="period_start" value="Period start" />
                        <x-text-input id="period_start" name="period_start" type="date" class="mt-1 block w-full" :value="old('period_start', now()->toDateString())" />
                        <x-input-error :messages="$errors->get('period_start')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="period_end" value="Period end" />
                        <x-text-input id="period_end" name="period_end" type="date" class="mt-1 block w-full" :value="old('period_end')" />
                        <p class="mt-1 text-xs text-gray-500">Blank = one month after the start.</p>
                        <x-input-error :messages="$errors->get('period_end')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="reference" value="Reference" />
                        <x-text-input id="reference" name="reference" type="text" class="mt-1 block w-full" :value="old('reference')" placeholder="Bank / transfer reference" />
                        <x-input-error :messages="$errors->get('reference')" class="mt-2" />
                    </div>

                    <div class="sm:col-span-2">
                        <x-input-label for="notes" value="Notes" />
                        <x-text-input id="notes" name="notes" type="text" class="mt-1 block w-full" :value="old('notes')" />
                        <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                    </div>

                    <div class="flex items-end">
                        <x-primary-button>Record payment</x-primary-button>
                    </div>
                </form>
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Subscriptions</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Customer</th>
                                <th scope="col" class="px-5 py-3 font-medium">Plan</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 font-medium">Ends</th>
                                <th scope="col" class="px-5 py-3 font-medium">Grace ends</th>
                                <th scope="col" class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($subscriptions as $subscription)
                                @php
                                    $inGrace = $subscription->ends_at && $subscription->ends_at->isPast()
                                        && $subscription->ends_at->copy()->addDays($graceDays)->isFuture();
                                @endphp
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $subscription->user?->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $subscription->user?->email }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">
                                        {{ $subscription->plan?->name }}
                                        <span class="block text-xs text-gray-500">{{ $subscription->intervalLabel() }}</span>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="rounded-full px-2 py-0.5 text-xs font-medium
                                            {{ $subscription->status === 'expired' ? 'bg-red-50 text-red-700' : ($inGrace ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700') }}">
                                            {{ $subscription->status === 'expired' ? 'Expired' : ($inGrace ? 'Grace' : ucfirst($subscription->status)) }}
                                        </span>
                                        @if ($subscription->cancel_at_period_end)
                                            <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Cancels</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-gray-500">{{ $subscription->ends_at?->translatedFormat('M j, Y') ?? '—' }}</td>
                                    <td class="px-5 py-3 text-gray-500">
                                        {{ $subscription->ends_at?->copy()->addDays($graceDays)->translatedFormat('M j, Y') ?? '—' }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            @if ($subscription->cancel_at_period_end)
                                                <form method="POST" action="{{ route('admin.billing.subscriptions.resume', $subscription->user) }}">
                                                    @csrf
                                                    <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Resume</button>
                                                </form>
                                            @elseif ($subscription->ends_at)
                                                <form method="POST" action="{{ route('admin.billing.subscriptions.cancel', $subscription->user) }}">
                                                    @csrf
                                                    <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Cancel at end</button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('admin.billing.subscriptions.downgrade', $subscription->user) }}"
                                                  onsubmit="return confirm('Move {{ addslashes($subscription->user?->name ?? 'this customer') }} to the free plan now?')">
                                                @csrf
                                                <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Free plan</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-6 text-center text-sm text-gray-500">No subscriptions yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-4">{{ $subscriptions->links() }}</div>
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Invoices</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Invoice</th>
                                <th scope="col" class="px-5 py-3 font-medium">Customer</th>
                                <th scope="col" class="px-5 py-3 font-medium">Description</th>
                                <th scope="col" class="px-5 py-3 font-medium">Amount</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 font-medium">Created</th>
                                <th scope="col" class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($invoices as $invoice)
                                <tr>
                                    <td class="px-5 py-3 font-medium text-gray-900">{{ $invoice->number }}</td>
                                    <td class="px-5 py-3">
                                        <p class="text-gray-900">{{ $invoice->user?->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $invoice->user?->email }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">{{ $invoice->description() }}</td>
                                    <td class="px-5 py-3 text-gray-700">{{ $invoice->formattedAmount() }}</td>
                                    <td class="px-5 py-3">
                                        <span class="rounded-full px-2 py-0.5 text-xs font-medium
                                            {{ $invoice->status === 'paid' ? 'bg-green-50 text-green-700' : ($invoice->status === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                                            {{ ucfirst($invoice->status) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3 text-gray-500">{{ $invoice->created_at->translatedFormat('M j, Y') }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <a href="{{ route('billing.invoices.show', $invoice) }}" target="_blank"
                                               class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">View</a>
                                            @if ($invoice->isPending())
                                                <form method="POST" action="{{ route('admin.billing.invoices.paid', $invoice) }}" class="flex items-center gap-1">
                                                    @csrf
                                                    <input type="text" name="reference" placeholder="Reference"
                                                           class="w-28 rounded-md border-gray-300 text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                                    <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md bg-brand-600 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Mark paid</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.billing.invoices.void', $invoice) }}">
                                                    @csrf
                                                    <button type="submit" class="inline-flex min-h-[32px] items-center rounded-md border border-red-200 px-2.5 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">Void</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-6 text-center text-sm text-gray-500">No invoices yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-4">{{ $invoices->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
