<x-app-layout>
    <x-slot name="title">Plans</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-gray-800">Plans</h2>
                    <p class="mt-1 text-sm text-gray-500">Pricing and limits shown to customers.</p>
                </div>
                <a href="{{ route('admin.plans.create') }}"
                   class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    New plan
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
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Plan</th>
                                <th scope="col" class="px-5 py-3 font-medium">Monthly</th>
                                <th scope="col" class="px-5 py-3 font-medium">Yearly</th>
                                <th scope="col" class="px-5 py-3 font-medium">Websites</th>
                                <th scope="col" class="px-5 py-3 font-medium">Domain</th>
                                <th scope="col" class="px-5 py-3 font-medium">Usage</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($plans as $plan)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $plan->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $plan->slug }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-gray-700">{{ $plan->allowsMonthly() ? $plan->formattedPrice() : '—' }}</td>
                                    <td class="px-5 py-3 text-gray-700">{{ $plan->formattedYearlyPrice() ?? '—' }}</td>
                                    <td class="px-5 py-3 text-gray-700">{{ $plan->max_sites ?? 'Unlimited' }}</td>
                                    <td class="px-5 py-3 text-gray-700">{{ $plan->custom_domain ? 'Yes' : 'No' }}</td>
                                    <td class="px-5 py-3 text-gray-500">
                                        {{ $plan->subscriptions_count }} subs &middot; {{ $plan->invoices_count }} invoices
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap gap-1">
                                            @if ($plan->is_default)
                                                <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">Default</span>
                                            @endif
                                            @if ($plan->isYearlyOnly())
                                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Yearly only</span>
                                            @endif
                                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $plan->is_active ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                                                {{ $plan->is_active ? 'Active' : 'Hidden' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        <div class="flex justify-end gap-2">
                                            <a href="{{ route('admin.plans.edit', $plan) }}"
                                               class="inline-flex min-h-[32px] items-center rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Edit</a>
                                            <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}"
                                                  onsubmit="return confirm('Delete the {{ addslashes($plan->name) }} plan?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        class="inline-flex min-h-[32px] items-center rounded-md border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
