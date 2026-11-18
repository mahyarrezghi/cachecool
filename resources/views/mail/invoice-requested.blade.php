<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">New plan request</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $invoice->user->name }} ({{ $invoice->user->email }}) requested the {{ $invoice->plan->name }} plan.
    </p>

    <table cellpadding="8" cellspacing="0" style="border-collapse: collapse; min-width: 320px;">
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Invoice</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->number }}</td>
        </tr>
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Subtotal</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->formattedSubtotal() }}</td>
        </tr>
        @if ($invoice->tax_cents > 0)
            <tr>
                <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Tax ({{ $invoice->taxRateLabel() }})</td>
                <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->formattedTax() }}</td>
            </tr>
        @endif
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Total</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->formattedAmount() }}</td>
        </tr>
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Created</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->created_at->format('M j, Y H:i') }}</td>
        </tr>
    </table>

    <p style="margin-top: 24px;">
        Mark it paid under <a href="{{ route('admin.billing.index') }}">Admin → Billing</a> after the payment arrives.
    </p>
</body>
</html>
