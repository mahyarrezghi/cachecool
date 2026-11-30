@php($tokens = [
    'domain' => $order->domain,
    'order_number' => $order->number,
    'site_name' => $order->site?->name ?? '—',
    'period_end' => $order->period_end?->translatedFormat('M j, Y') ?? '—',
    'price' => $order->formattedPrice(),
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">
        {{ \App\Support\EmailTemplates::text('domain-order-completed', $order->isRenewal() ? 'heading_renewal' : 'heading', $tokens) }}
    </h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $order->domain }}
    </p>

    <p style="margin: 0 0 16px;">
        Order: {{ $order->number }}<br>
        @if ($order->site)
            Website: {{ $order->site->name }}<br>
        @endif
        @if ($order->period_end)
            Valid until: {{ $tokens['period_end'] }}<br>
        @endif
        Price: {{ $tokens['price'] }}
    </p>

    @if ($order->site)
        <p style="margin-top: 24px;">
            <a href="{{ route('sites.show', $order->site) }}">{{ \App\Support\EmailTemplates::text('domain-order-completed', 'button', $tokens) }}</a>
        </p>
    @endif
</body>
</html>
