@php
    $billingUser = auth()->user();
    $billingSubscription = $billingUser?->subscription()->with('plan')->first();
    $billingAccess = app(\App\Services\Billing\PlanAccess::class);
    $billingEndsAt = $billingSubscription?->ends_at;
    $billingInGrace = $billingEndsAt && $billingEndsAt->isPast()
        && $billingEndsAt->copy()->addDays($billingAccess->graceDays())->isFuture();
    $billingExpired = $billingUser
        && ! $billingUser->isAdmin()
        && ($billingSubscription?->status === 'expired'
            || ($billingEndsAt && $billingEndsAt->isPast() && ! $billingInGrace));
@endphp

@if ($billingUser && ! $billingUser->isAdmin())
    @if ($billingExpired)
        <div class="border-b border-red-200 bg-red-50">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm text-red-800 sm:px-6 lg:px-8">
                <span>Your plan expired. Extra websites and custom domains are offline.</span>
                <a href="{{ route('billing.index') }}" class="font-medium underline">Renew now</a>
            </div>
        </div>
    @elseif ($billingInGrace)
        <div class="border-b border-amber-200 bg-amber-50">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm text-amber-800 sm:px-6 lg:px-8">
                <span>Your plan ended on {{ $billingEndsAt->translatedFormat('M j, Y') }}. Renew to keep paid features.</span>
                <a href="{{ route('billing.index') }}" class="font-medium underline">Review plan</a>
            </div>
        </div>
    @elseif ($billingSubscription?->cancel_at_period_end)
        <div class="border-b border-gray-200 bg-gray-50">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm text-gray-700 sm:px-6 lg:px-8">
                <span>Your plan will not renew. Access ends {{ $billingEndsAt?->translatedFormat('M j, Y') }}.</span>
                <a href="{{ route('billing.index') }}" class="font-medium underline">Keep my plan</a>
            </div>
        </div>
    @endif
@endif
