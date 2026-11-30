@php($tokens = [
    'user_name' => $subscription->user->name,
    'user_email' => $subscription->user->email,
    'plan' => $subscription->plan?->name ?? '—',
    'date' => $subscription->ends_at?->translatedFormat('M j, Y') ?? '—',
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('admin-subscription-expired', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $tokens['user_name'] }} ({{ $tokens['user_email'] }})
    </p>

    <p style="margin: 0 0 16px;">
        Plan: {{ $tokens['plan'] }}<br>
        Ended: {{ $tokens['date'] }}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('admin.billing.index') }}">{{ \App\Support\EmailTemplates::text('admin-subscription-expired', 'button', $tokens) }}</a>
    </p>
</body>
</html>
