<x-app-layout>
    <x-slot name="title">Billing details</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Billing details</h2>
            <p class="mt-1 text-sm text-gray-500">Used on your invoices and required by some payment methods.</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-white px-5 py-5 shadow-xs">
                <form method="POST" action="{{ route('billing.details.update') }}" class="space-y-5">
                    @csrf
                    @method('PATCH')

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="billing_name" value="Full name" />
                            <x-text-input id="billing_name" name="billing_name" type="text" class="mt-1 block w-full"
                                          :value="old('billing_name', $user->billing_name ?? $user->name)" required autocomplete="name" />
                            <x-input-error :messages="$errors->get('billing_name')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="billing_company" value="Company (optional)" />
                            <x-text-input id="billing_company" name="billing_company" type="text" class="mt-1 block w-full"
                                          :value="old('billing_company', $user->billing_company)" autocomplete="organization" />
                            <x-input-error :messages="$errors->get('billing_company')" class="mt-2" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="billing_vat_id" value="VAT / tax ID (optional)" />
                            <x-text-input id="billing_vat_id" name="billing_vat_id" type="text" class="mt-1 block w-full"
                                          :value="old('billing_vat_id', $user->billing_vat_id)" />
                            <x-input-error :messages="$errors->get('billing_vat_id')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="billing_country" value="Country" />
                            <select id="billing_country" name="billing_country" required autocomplete="country"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                                <option value="">Select a country…</option>
                                @foreach ($countries as $code => $name)
                                    <option value="{{ $code }}" @selected(old('billing_country', $user->billing_country) === $code)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('billing_country')" class="mt-2" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="billing_address_line1" value="Address" />
                        <x-text-input id="billing_address_line1" name="billing_address_line1" type="text" class="mt-1 block w-full"
                                      :value="old('billing_address_line1', $user->billing_address_line1)" required autocomplete="address-line1" />
                        <x-input-error :messages="$errors->get('billing_address_line1')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="billing_address_line2" value="Address line 2 (optional)" />
                        <x-text-input id="billing_address_line2" name="billing_address_line2" type="text" class="mt-1 block w-full"
                                      :value="old('billing_address_line2', $user->billing_address_line2)" autocomplete="address-line2" />
                        <x-input-error :messages="$errors->get('billing_address_line2')" class="mt-2" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="billing_city" value="City" />
                            <x-text-input id="billing_city" name="billing_city" type="text" class="mt-1 block w-full"
                                          :value="old('billing_city', $user->billing_city)" required autocomplete="address-level2" />
                            <x-input-error :messages="$errors->get('billing_city')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="billing_postal_code" value="Postal code" />
                            <x-text-input id="billing_postal_code" name="billing_postal_code" type="text" class="mt-1 block w-full"
                                          :value="old('billing_postal_code', $user->billing_postal_code)" required autocomplete="postal-code" />
                            <x-input-error :messages="$errors->get('billing_postal_code')" class="mt-2" />
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <x-primary-button>Save billing details</x-primary-button>
                        <a href="{{ route('billing.index') }}"
                           class="rounded text-sm font-medium text-gray-600 underline underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Back to billing</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
