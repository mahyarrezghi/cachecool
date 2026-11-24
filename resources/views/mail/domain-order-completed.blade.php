<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">
        {{ $order->isRenewal() ? 'Domain renewed' : 'Domain registered' }}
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
            Valid until: {{ $order->period_end->format('M j, Y') }}<br>
        @endif
        Price: {{ $order->formattedPrice() }}
    </p>

    @if ($order->site)
        <p style="margin-top: 24px;">
            <a href="{{ route('sites.show', $order->site) }}">Manage your website</a>
        </p>
    @endif
</body>
</html>
