<x-app-layout>
    <x-slot name="title">Checkout</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Checkout</h2>
            <p class="mt-1 text-sm text-gray-500">Choose how you want to pay invoice {{ $invoice->number }}.</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white px-5 py-5 shadow-xs">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-4">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-gray-500">Invoice</p>
                        <h3 class="mt-1 font-semibold text-gray-900">{{ $invoice->number }}</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            {{ $invoice->description() }} &middot; {{ $invoice->intervalLabel() }}
                        </p>
                    </div>
                    <p class="text-lg font-semibold text-gray-900">{{ $invoice->formattedAmount() }}</p>
                </div>

                <dl class="mt-4 space-y-1 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-600">Subtotal</dt>
                        <dd class="text-gray-900">{{ $invoice->formattedSubtotal() }}</dd>
                    </div>
                    @if ($invoice->hasDiscount())
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-gray-600">Discount ({{ $invoice->discount_code }})</dt>
                            <dd class="text-green-700">&minus;{{ $invoice->formattedDiscount() }}</dd>
                        </div>
                    @endif
                    @if ($invoice->tax_cents > 0)
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-gray-600">Tax ({{ $invoice->taxRateLabel() }})</dt>
                            <dd class="text-gray-900">{{ $invoice->formattedTax() }}</dd>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-3 border-t border-gray-100 pt-2 font-semibold">
                        <dt>Total</dt>
                        <dd>{{ $invoice->formattedAmount() }}</dd>
                    </div>
                </dl>

                @unless ($invoice->isDomainOrder())
                    <div class="mt-5 border-t border-gray-100 pt-4">
                        @if ($invoice->hasDiscount())
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-sm text-gray-700">
                                    Code <span class="font-mono font-medium">{{ $invoice->discount_code }}</span> applied.
                                    You save {{ $invoice->formattedDiscount() }}.
                                </p>
                                <form method="POST" action="{{ route('billing.checkout.discount.remove', $invoice) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-secondary-button type="submit">Remove code</x-secondary-button>
                                </form>
                            </div>
                        @else
                            <form method="POST" action="{{ route('billing.checkout.discount.apply', $invoice) }}"
                                  class="flex flex-wrap items-end gap-3">
                                @csrf
                                <div class="min-w-[12rem] flex-1">
                                    <x-input-label for="code" value="Discount code" />
                                    <x-text-input id="code" name="code" type="text" class="mt-1 block w-full font-mono uppercase"
                                                  :value="old('code')" autocomplete="off" placeholder="SUMMER20" />
                                </div>
                                <x-secondary-button type="submit">Apply code</x-secondary-button>
                            </form>
                        @endif
                    </div>
                @endunless

                @if ($billingGated->isNotEmpty())
                    <div role="note" class="mt-5 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Add your billing details to pay with {{ $billingGated->pluck('label')->join(', ', ' or ') }}.
                        <a href="{{ route('billing.details.edit') }}"
                           class="font-medium underline underline-offset-2 hover:text-amber-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-amber-500">Add billing details</a>
                    </div>
                @endif

                @if ($methods === [])
                    <p class="mt-5 text-sm text-gray-600">
                        No payment methods are available right now. Please contact support.
                    </p>
                    <a href="{{ route('billing.index') }}"
                       class="mt-4 inline-block rounded text-sm font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Back to billing</a>
                @else
                    <form method="POST" action="{{ route('billing.checkout.start', $invoice) }}" class="mt-5 space-y-4">
                        @csrf

                        <div class="space-y-3">
                            @foreach ($methods as $key => $method)
                                <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
                                    <input type="radio" name="method" value="{{ $key }}" @checked($loop->first)
                                           class="mt-0.5 border-gray-300 text-brand-600 focus:ring-brand-500">
                                    <span>
                                        <span class="block text-sm font-medium text-gray-900">{{ $method['label'] }}</span>
                                        <span class="mt-0.5 block text-xs text-gray-500">{{ $method['description'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <x-primary-button>Continue</x-primary-button>
                            <a href="{{ route('billing.details.edit') }}"
                               class="rounded text-sm font-medium text-gray-600 underline underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Edit billing details</a>
                            <a href="{{ route('billing.index') }}"
                               class="rounded text-sm font-medium text-gray-600 underline underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cancel</a>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
