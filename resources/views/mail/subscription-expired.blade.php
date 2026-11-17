<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Your plan has expired</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        Your {{ $subscription->plan->name }} plan ended on {{ $subscription->ends_at?->format('M j, Y') }}.
        Your account is now on the limits of the free plan: websites beyond that limit and custom domains
        stop serving until you renew. Your content is safe.
    </p>
    <p>
        <a href="{{ route('billing.index') }}">Renew your plan</a>
    </p>
</body>
</html>
