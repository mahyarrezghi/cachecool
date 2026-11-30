@php($tokens = [
    'plan' => $subscription->plan->name,
    'date' => $subscription->ends_at?->translatedFormat('M j, Y') ?? '—',
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('subscription-reminder', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {!! \App\Support\EmailTemplates::html('subscription-reminder', 'body', $tokens) !!}
    </p>
    <p>
        <a href="{{ route('billing.index') }}">{{ \App\Support\EmailTemplates::text('subscription-reminder', 'button', $tokens) }}</a>
    </p>
</body>
</html>
