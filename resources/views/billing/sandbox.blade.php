<x-app-layout>
    <x-slot name="title">Sandbox checkout</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Sandbox checkout</h2>
            <p class="mt-1 text-sm text-gray-500">This is a simulated payment for testing. No real charge is made.</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div role="status" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Sandbox mode: approving this payment completes the invoice without a real transaction.
            </div>

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white px-5 py-5 shadow-xs">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-gray-500">Invoice</p>
                        <h3 class="mt-1 font-semibold text-gray-900">{{ $invoice->number }}</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            {{ $invoice->description() }} &middot; {{ $invoice->intervalLabel() }}
                        </p>
                    </div>
                    <p class="text-lg font-semibold text-gray-900">{{ $invoice->formattedAmount() }}</p>
                </div>

                <dl class="mt-5 grid gap-3 border-t border-gray-100 pt-5 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Billing period starts</dt>
                        <dd class="mt-1 text-gray-700">{{ $invoice->period_start?->translatedFormat('M j, Y') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Billing period ends</dt>
                        <dd class="mt-1 text-gray-700">{{ $invoice->period_end?->translatedFormat('M j, Y') ?? '—' }}</dd>
                    </div>
                </dl>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <form method="POST" action="{{ route('billing.sandbox.pay', $invoice) }}">
                        @csrf
                        <input type="hidden" name="outcome" value="success">
                        <x-primary-button>Simulate successful payment</x-primary-button>
                    </form>

                    <form method="POST" action="{{ route('billing.sandbox.pay', $invoice) }}">
                        @csrf
                        <input type="hidden" name="outcome" value="failure">
                        <x-secondary-button>Simulate failure</x-secondary-button>
                    </form>

                    <a href="{{ route('billing.index') }}"
                       class="rounded text-sm font-medium text-gray-600 underline underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
