@php($tokens = [
    'domain' => $order->domain,
    'order_number' => $order->number,
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('domain-order-cancelled', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $order->domain }}
    </p>

    <p style="margin: 0 0 24px;">
        {!! \App\Support\EmailTemplates::html('domain-order-cancelled', 'body', $tokens) !!}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('sites.index') }}">{{ \App\Support\EmailTemplates::text('domain-order-cancelled', 'button', $tokens) }}</a>
    </p>
</body>
</html>
