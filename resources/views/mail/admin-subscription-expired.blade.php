<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Plan expired</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $subscription->user->name }} ({{ $subscription->user->email }})
    </p>

    <p style="margin: 0 0 16px;">
        Plan: {{ $subscription->plan?->name ?? '—' }}<br>
        Ended: {{ $subscription->ends_at?->format('M j, Y') ?? '—' }}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('admin.billing.index') }}">Open billing in the admin area</a>
    </p>
</body>
</html>
