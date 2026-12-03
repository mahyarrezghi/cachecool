<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $invoice->number }} — {{ \App\Support\Branding::name() }}</title>


    @vite(['resources/css/app.css'])
</head>
<body class="bg-gray-100 font-sans text-gray-900 antialiased">
    <div class="mx-auto max-w-3xl px-4 py-10">
        <div class="mb-4 flex justify-end print:hidden">
            <button type="button" onclick="window.print()"
                    class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700">
                Print / Save as PDF
            </button>
        </div>

        <div class="rounded-lg border border-gray-200 bg-white p-8 shadow-xs">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-200 pb-6">
                <div>
                    @php($issuer = $company ?: \App\Support\Branding::name())
                    @if ($logo = \App\Support\Branding::logoUrl())
                        <img src="{{ $logo }}" alt="{{ $issuer }}" class="mb-2 h-10 w-auto max-w-[14rem] object-contain">
                    @endif
                    <h1 class="text-xl font-semibold">{{ $issuer }}</h1>
                    <p class="mt-1 text-sm text-gray-500">Invoice {{ $invoice->number }}</p>
                </div>
                <div class="text-right text-sm text-gray-500">
                    <p>Issued {{ ($invoice->paid_at ?? $invoice->created_at)->translatedFormat('M j, Y') }}</p>
                    <p class="mt-1">
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium
                            {{ $invoice->status === 'paid' ? 'bg-green-50 text-green-700' : ($invoice->status === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">
                            {{ ucfirst($invoice->status) }}
                        </span>
                    </p>
                </div>
            </div>

            <div class="grid gap-6 border-b border-gray-200 py-6 sm:grid-cols-2">
                <div>
                    <p class="text-xs uppercase tracking-wide text-gray-500">Billed to</p>
                    <p class="mt-1 font-medium">{{ $invoice->billing_name ?: ($invoice->user?->name ?? 'Deleted account') }}</p>
                    @if ($invoice->billing_company)
                        <p class="text-sm text-gray-700">{{ $invoice->billing_company }}</p>
                    @endif
                    @if ($invoice->billing_vat_id)
                        <p class="text-sm text-gray-500">VAT / Tax ID: {{ $invoice->billing_vat_id }}</p>
                    @endif
                    @if ($invoice->billing_address_line1)
                        <p class="text-sm text-gray-500">{{ $invoice->billing_address_line1 }}</p>
                    @endif
                    @if ($invoice->billing_address_line2)
                        <p class="text-sm text-gray-500">{{ $invoice->billing_address_line2 }}</p>
                    @endif
                    @if ($invoice->billing_postal_code || $invoice->billing_city)
                        <p class="text-sm text-gray-500">{{ trim($invoice->billing_postal_code.' '.$invoice->billing_city) }}</p>
                    @endif
                    @if ($invoice->billing_country)
                        <p class="text-sm text-gray-500">{{ config('countries.'.$invoice->billing_country) ?? $invoice->billing_country }}</p>
                    @endif
                    <p class="text-sm text-gray-500">{{ $invoice->user?->email }}</p>
                </div>
                <div class="sm:text-right">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Billing period</p>
                    <p class="mt-1 text-sm text-gray-700">
                        {{ $invoice->period_start?->translatedFormat('M j, Y') ?? '—' }}
                        &ndash; {{ $invoice->period_end?->translatedFormat('M j, Y') ?? '—' }}
                    </p>
                </div>
            </div>

            <table class="mt-6 w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="pb-2 font-medium">Description</th>
                        <th class="pb-2 text-right font-medium">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-t border-gray-100">
                        <td class="py-3">
                            {{ $invoice->description() }} ({{ $invoice->intervalLabel() }})
                            @if ($invoice->method)
                                <span class="block text-xs text-gray-500">Payment method: {{ ucfirst($invoice->method) }}</span>
                            @endif
                            @if ($invoice->reference)
                                <span class="block text-xs text-gray-500">Reference: {{ $invoice->reference }}</span>
                            @endif
                        </td>
                        <td class="py-3 text-right">{{ $invoice->formattedSubtotal() }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    @if ($invoice->hasDiscount())
                        <tr class="border-t border-gray-200">
                            <td class="py-1 text-gray-600">Discount ({{ $invoice->discount_code }})</td>
                            <td class="py-1 text-right text-gray-600">&minus;{{ $invoice->formattedDiscount() }}</td>
                        </tr>
                    @endif
                    @if ($invoice->tax_cents > 0)
                        <tr class="border-t border-gray-200">
                            <td class="py-1 text-gray-600">Tax ({{ $invoice->taxRateLabel() }})</td>
                            <td class="py-1 text-right text-gray-600">{{ $invoice->formattedTax() }}</td>
                        </tr>
                    @endif
                    <tr class="border-t border-gray-200">
                        <td class="py-3 font-semibold">Total</td>
                        <td class="py-3 text-right font-semibold">{{ $invoice->formattedAmount() }}</td>
                    </tr>
                </tfoot>
            </table>

            @if ($invoice->notes)
                <p class="mt-6 whitespace-pre-line border-t border-gray-200 pt-4 text-sm text-gray-600">{{ $invoice->notes }}</p>
            @endif
        </div>

        <p class="mt-4 text-center text-sm print:hidden">
            <a href="{{ route('billing.index') }}" class="rounded text-brand-600 underline underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">&larr; Back to billing</a>
        </p>
    </div>
</body>
</html>
