@php
    $mode = $mode ?? 'billing';
    $currentInterval = $currentInterval ?? null;
@endphp

<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    @foreach ($plans as $plan)
        @php($current = $currentPlan && $currentPlan->id === $plan->id)
        <div class="flex flex-col rounded-lg border bg-white p-5 shadow-sm {{ $current ? 'border-brand-400 ring-1 ring-brand-400' : 'border-gray-200' }}">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h4 class="font-semibold text-gray-900">{{ $plan->name }}</h4>
                    @if ($plan->description)
                        <p class="mt-1 text-sm text-gray-500">{{ $plan->description }}</p>
                    @endif
                </div>
                @if ($current)
                    <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">Current</span>
                @endif
            </div>

            <p class="mt-4 text-2xl font-semibold text-gray-900">{{ $plan->formattedPriceFor($plan->defaultInterval()) }}</p>
            @if (! $plan->isYearlyOnly() && $plan->formattedYearlyPrice())
                <p class="text-sm text-gray-500">or {{ $plan->formattedYearlyPrice() }}</p>
            @endif
            <p class="mt-1 text-sm text-gray-500">{{ $plan->siteLimitLabel() }}</p>

            @if (is_array($plan->features) && $plan->features !== [])
                <ul class="mt-4 space-y-1.5 text-sm text-gray-600">
                    @foreach ($plan->features as $feature)
                        <li class="flex gap-2">
                            <span class="text-brand-600">&check;</span>
                            <span>{{ $feature }}</span>
                        </li>
                    @endforeach
                    <li class="flex gap-2">
                        <span class="text-brand-600">&check;</span>
                        <span>{{ $plan->custom_domain ? 'Custom domains' : 'Platform subdomain only' }}</span>
                    </li>
                </ul>
            @endif

            <div class="mt-auto space-y-2 pt-5">
                @if ($mode === 'public')
                    <a href="{{ route('register') }}"
                       class="inline-flex min-h-[40px] w-full items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        Get started
                    </a>
                @elseif ($current)
                    <span class="inline-flex w-full items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-500">
                        Your plan{{ $currentInterval ? ' ('.($currentInterval === 'year' ? 'yearly' : 'monthly').')' : '' }}
                    </span>
                    @if (! $plan->isFree() && $currentInterval === 'month' && $plan->hasYearlyPrice())
                        <form method="POST" action="{{ route('billing.subscribe', $plan) }}">
                            @csrf
                            <input type="hidden" name="interval" value="year">
                            <x-secondary-button type="submit" class="w-full justify-center">Switch to yearly</x-secondary-button>
                        </form>
                    @elseif ($currentInterval === 'year' && $plan->allowsMonthly())
                        <form method="POST" action="{{ route('billing.subscribe', $plan) }}">
                            @csrf
                            <input type="hidden" name="interval" value="month">
                            <x-secondary-button type="submit" class="w-full justify-center">Switch to monthly</x-secondary-button>
                        </form>
                    @endif
                @else
                    <form method="POST" action="{{ route('billing.subscribe', $plan) }}"
                          @if ($plan->isFree()) onsubmit="return confirm('Switch to the free plan now? Paid features will stop immediately.')" @endif>
                        @csrf
                        @if (! $plan->isFree())
                            <input type="hidden" name="interval" value="{{ $plan->defaultInterval() }}">
                        @endif
                        <x-primary-button class="w-full justify-center">
                            {{ $plan->isFree() ? 'Switch to Free' : 'Choose '.$plan->name.' '.($plan->isYearlyOnly() ? 'yearly' : 'monthly') }}
                        </x-primary-button>
                    </form>
                    @if (! $plan->isYearlyOnly() && $plan->formattedYearlyPrice())
                        <form method="POST" action="{{ route('billing.subscribe', $plan) }}">
                            @csrf
                            <input type="hidden" name="interval" value="year">
                            <x-secondary-button type="submit" class="w-full justify-center">Choose yearly</x-secondary-button>
                        </form>
                    @endif
                @endif
            </div>
        </div>
    @endforeach
</div>

@if ($plans->isEmpty())
    <p class="rounded-lg border border-dashed border-gray-300 bg-white px-5 py-8 text-center text-sm text-gray-500">
        No plans are available right now.
    </p>
@endif
