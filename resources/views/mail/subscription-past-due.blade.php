<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Payment past due</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $subscription->plan?->name ?? 'Your' }} plan
    </p>

    <p style="margin: 0 0 24px;">
        Your plan ended on {{ $subscription->ends_at?->format('M j, Y') ?? '—' }} and is now past due.
        Renew before the grace period ends to keep your website online.
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('billing.index') }}">Renew your plan</a>
    </p>
</body>
</html>
