<x-app-layout>
    <x-slot name="title">Buy a domain</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('sites.show', $site) }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; {{ $site->name }}</a>
            <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">Buy a domain</h2>
            <p class="mt-1 text-sm text-gray-500">Search for a name with or without a TLD, then choose an available option.</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-900">Find a domain</h3>
                    <p class="mt-1 text-sm text-gray-500">Only available domains are shown.</p>
                </div>

                <form method="GET" action="{{ route('sites.domains.buy.search', $site) }}" class="flex flex-wrap items-end gap-3 px-5 py-5">
                    <div class="min-w-[16rem] flex-1">
                        <x-input-label for="q" value="Domain" />
                        <x-text-input id="q" name="q" type="text" class="mt-1 block w-full" :value="old('q', $query)" placeholder="mybrand or mybrand.com" required />
                    </div>
                    <x-primary-button>Check availability</x-primary-button>
                </form>
            </div>

            @if ($query !== '')
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-900">Available options</h3>
                        <p class="mt-1 text-sm text-gray-500">Prices are per year and include our service fee. Tax may be added at checkout.</p>
                    </div>

                    @if ($error)
                        <p class="px-5 py-6 text-sm text-gray-600">{{ $error }}</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                    <tr>
                                        <th scope="col" class="px-5 py-3 font-medium">Domain</th>
                                        <th scope="col" class="px-5 py-3 font-medium">Price</th>
                                        <th scope="col" class="px-5 py-3 text-right font-medium">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($results as $result)
                                        <tr>
                                            <td class="px-5 py-3 font-medium text-gray-900">{{ $result['domain'] }}</td>
                                            <td class="px-5 py-3 text-gray-700">
                                                €{{ number_format($result['price_cents'] / 100, 2) }}
                                                <span class="text-xs text-gray-500">/ year</span>
                                            </td>
                                            <td class="px-5 py-3">
                                                <form method="POST" action="{{ route('sites.domains.buy', $site) }}" class="flex justify-end">
                                                    @csrf
                                                    <input type="hidden" name="domain" value="{{ $result['domain'] }}">
                                                    <input type="hidden" name="price_cents" value="{{ $result['price_cents'] }}">
                                                    <x-primary-button>Buy {{ $result['domain'] }}</x-primary-button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
