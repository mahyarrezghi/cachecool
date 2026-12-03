<x-app-layout>
    <x-slot name="title">Redirecting to payment</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Redirecting to payment</h2>
            <p class="mt-1 text-sm text-gray-500">We are preparing your {{ $gateway->label() }} checkout.</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="rounded-lg border border-gray-200 bg-white px-5 py-6 shadow-xs">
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

                <div class="mt-5 flex items-center gap-3" role="status" aria-live="polite">
                    <span id="gateway-spinner" class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-brand-200 border-t-brand-600"></span>
                    <p id="gateway-status" class="text-sm text-gray-700">Connecting to {{ $gateway->label() }}…</p>
                </div>

                <p id="gateway-error" role="alert" class="mt-4 hidden rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"></p>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <button id="gateway-retry" type="button"
                            class="hidden inline-flex items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs transition hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        Try again
                    </button>

                    <a href="{{ route('billing.index') }}"
                       class="rounded text-sm font-medium text-gray-600 underline underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cancel</a>
                </div>

                <noscript>
                    <p class="mt-4 text-sm text-gray-600">
                        JavaScript is required to continue to the payment provider. Enable it and reload this page.
                    </p>
                </noscript>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const endpoint = @json(route('billing.gateway.url', ['invoice' => $invoice, 'method' => $method]));
            const label = @json($gateway->label());
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            const status = document.getElementById('gateway-status');
            const error = document.getElementById('gateway-error');
            const retry = document.getElementById('gateway-retry');
            const spinner = document.getElementById('gateway-spinner');

            const connect = async () => {
                retry.classList.add('hidden');
                error.classList.add('hidden');
                spinner.classList.remove('hidden');
                status.textContent = `Connecting to ${label}…`;

                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 25000);

                try {
                    const response = await fetch(endpoint, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        signal: controller.signal,
                    });
                    const data = await response.json().catch(() => ({}));

                    if (response.ok && data.url) {
                        window.location.replace(data.url);
                        return;
                    }

                    throw new Error(data.error || 'This payment method is temporarily unavailable.');
                } catch (exception) {
                    error.textContent = exception.name === 'AbortError'
                        ? 'The payment provider is taking too long to respond. Please try again.'
                        : (exception.message || 'Could not reach the payment provider.');
                    error.classList.remove('hidden');
                    spinner.classList.add('hidden');
                    status.textContent = 'Connection failed';
                    retry.classList.remove('hidden');
                } finally {
                    clearTimeout(timer);
                }
            };

            retry.addEventListener('click', connect);
            connect();
        })();
    </script>
</x-app-layout>
