@php($tokens = [
    'invoice_number' => $invoice->number,
    'invoice_description' => $invoice->description(),
    'amount' => $invoice->formattedAmount(),
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('invoice-voided', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $invoice->number }}
    </p>

    <p style="margin: 0 0 24px;">
        {!! \App\Support\EmailTemplates::html('invoice-voided', 'body', $tokens) !!}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('billing.index') }}">{{ \App\Support\EmailTemplates::text('invoice-voided', 'button', $tokens) }}</a>
    </p>
</body>
</html>
