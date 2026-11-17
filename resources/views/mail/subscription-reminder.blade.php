<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Your plan renews soon</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        Your {{ $subscription->plan->name }} plan ends on {{ $subscription->ends_at?->format('M j, Y') }}.
        Renew to keep extra websites and custom domains online.
    </p>
    <p>
        <a href="{{ route('billing.index') }}">Review your plan</a>
    </p>
</body>
</html>
