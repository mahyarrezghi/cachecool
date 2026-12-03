@php
    $mode = $mode ?? 'billing';
    $currentInterval = $currentInterval ?? null;
    $headingLevel = $headingLevel ?? 4;

    // No popularity data, so recommend the cheapest plan that unlocks a custom domain.
    $recommendedId = $recommendedId ?? $plans->first(fn ($plan) => ! $plan->isFree() && $plan->custom_domain)?->id;
@endphp

<div class="grid gap-6 pt-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach ($plans as $plan)
        @php
            $current = $currentPlan && $currentPlan->id === $plan->id;
            $recommended = ! $current && $plan->id === $recommendedId;
            $siteLabel = $plan->siteLimitLabel();
            $domainLabel = $plan->custom_domain ? 'Custom domains' : 'Platform subdomain';
            $features = collect(is_array($plan->features) ? $plan->features : [])
                ->map(fn ($feature) => trim((string) $feature))
                ->reject(fn ($feature) => $feature === '')
                ->reject(fn ($feature) => in_array(mb_strtolower($feature), [mb_strtolower($siteLabel), mb_strtolower($domainLabel)], true))
                ->values();
            $saving = $plan->yearlySavingPercent();
        @endphp

        <div class="relative flex flex-col rounded-2xl border bg-white p-6 shadow-xs {{ $recommended ? 'border-brand-600 ring-1 ring-brand-600' : 'border-gray-200' }}">
            @if ($recommended)
                <span class="absolute -top-3 left-6 rounded-full bg-brand-600 px-3 py-0.5 text-xs font-semibold uppercase tracking-wide text-white">Best for most</span>
            @endif

            <div class="flex items-start justify-between gap-2">
                <h{{ $headingLevel }} class="text-lg font-semibold text-gray-900">{{ $plan->name }}</h{{ $headingLevel }}>
                @if ($current)
                    <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">Current</span>
                @endif
            </div>
            @if ($plan->description)
                <p class="mt-1 text-sm text-gray-500">{{ $plan->description }}</p>
            @endif

            <div class="mt-5">
                <p class="text-4xl font-semibold tracking-tight text-gray-900">{{ $plan->formattedPriceFor($plan->defaultInterval()) }}</p>
                @if ($plan->isYearlyOnly())
                    <p class="mt-1 text-sm text-gray-500">Billed yearly</p>
                @elseif ($plan->formattedYearlyPrice())
                    <p class="mt-1 text-sm text-gray-500">
                        or {{ $plan->formattedYearlyPrice() }}@if ($saving) · save {{ $saving }}%@endif
                    </p>
                @endif
            </div>

            <ul class="mt-5 space-y-2 border-t border-gray-100 pt-5 text-sm text-gray-700">
                <li class="flex gap-2">
                    <span class="text-brand-600" aria-hidden="true">&check;</span>
                    <span>{{ $siteLabel }}</span>
                </li>
                <li class="flex gap-2">
                    <span class="text-brand-600" aria-hidden="true">&check;</span>
                    <span>{{ $domainLabel }}</span>
                </li>
                @foreach ($features as $feature)
                    <li class="flex gap-2">
                        <span class="text-brand-600" aria-hidden="true">&check;</span>
                        <span>{{ $feature }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="mt-auto space-y-2 pt-6">
                @if ($mode === 'public')
                    <x-button :href="auth()->check() ? route('billing.index') : route('register')"
                              :variant="$recommended ? 'primary' : 'secondary'"
                              class="w-full">
                        {{ auth()->check() ? 'Manage plan' : ($plan->isFree() ? 'Start free' : 'Start with '.$plan->name) }}
                    </x-button>
                @elseif ($current)
                    <span class="inline-flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-500">
                        Your plan{{ $currentInterval ? ' ('.($currentInterval === 'year' ? 'yearly' : 'monthly').')' : '' }}
                    </span>
                    @if (! $plan->isFree() && $currentInterval === 'month' && $plan->hasYearlyPrice())
                        <form method="POST" action="{{ route('billing.subscribe', $plan) }}">
                            @csrf
                            <input type="hidden" name="interval" value="year">
                            <x-secondary-button type="submit" class="w-full justify-center">Switch to yearly{{ $saving ? ' (save '.$saving.'%)' : '' }}</x-secondary-button>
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
                            <x-secondary-button type="submit" class="w-full justify-center">Choose yearly{{ $saving ? ' (save '.$saving.'%)' : '' }}</x-secondary-button>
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
