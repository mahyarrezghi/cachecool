@php($tokens = [
    'plan' => $subscription->plan?->name ?? 'Your',
    'date' => $subscription->ends_at?->translatedFormat('M j, Y') ?? '—',
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('subscription-past-due', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $tokens['plan'] }} plan
    </p>

    <p style="margin: 0 0 24px;">
        {!! \App\Support\EmailTemplates::html('subscription-past-due', 'body', $tokens) !!}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('billing.index') }}">{{ \App\Support\EmailTemplates::text('subscription-past-due', 'button', $tokens) }}</a>
    </p>
</body>
</html>
