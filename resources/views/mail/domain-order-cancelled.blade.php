<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Domain order cancelled</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $order->domain }}
    </p>

    <p style="margin: 0 0 24px;">
        Order {{ $order->number }} has been cancelled. Any pending invoice for it was voided,
        so there is nothing left to pay.
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('sites.index') }}">Go to your websites</a>
    </p>
</body>
</html>
