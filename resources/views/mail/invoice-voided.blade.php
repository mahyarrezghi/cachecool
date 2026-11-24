<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Invoice cancelled</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $invoice->number }}
    </p>

    <p style="margin: 0 0 24px;">
        Your invoice for {{ $invoice->description() }} ({{ $invoice->formattedAmount() }}) has been voided.
        There is nothing left to pay for it.
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('billing.index') }}">Go to billing</a>
    </p>
</body>
</html>
