@php($tokens = [
    'invoice_number' => $invoice->number,
    'amount' => $invoice->formattedAmount(),
    'customer_name' => $invoice->user?->name ?? '—',
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('invoice-paid', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">{!! \App\Support\EmailTemplates::html('invoice-paid', 'intro', $tokens) !!}</p>

    <table cellpadding="8" cellspacing="0" style="border-collapse: collapse; min-width: 320px;">
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Invoice</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->number }}</td>
        </tr>
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Description</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->description() }} ({{ $invoice->intervalLabel() }})</td>
        </tr>
        <tr>
            <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Subtotal</td>
            <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->formattedSubtotal() }}</td>
        </tr>
        @if ($invoice->hasDiscount())
            <tr>
                <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Discount ({{ $invoice->discount_code }})</td>
                <td style="border-bottom: 1px solid #e5e7eb;">&minus;{{ $invoice->formattedDiscount() }}</td>
            </tr>
        @endif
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
        @if ($invoice->period_end)
            <tr>
                <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Paid through</td>
                <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->period_end->translatedFormat('M j, Y') }}</td>
            </tr>
        @endif
        @if ($invoice->reference)
            <tr>
                <td style="border-bottom: 1px solid #e5e7eb; font-weight: bold;">Reference</td>
                <td style="border-bottom: 1px solid #e5e7eb;">{{ $invoice->reference }}</td>
            </tr>
        @endif
    </table>

    <p style="margin-top: 24px;">
        <a href="{{ route('billing.invoices.show', $invoice) }}">{{ \App\Support\EmailTemplates::text('invoice-paid', 'button', $tokens) }}</a>
    </p>
</body>
</html>
