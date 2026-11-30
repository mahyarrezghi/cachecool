<x-app-layout>
    <x-slot name="title">{{ $discount->exists ? 'Edit discount code' : 'New discount code' }}</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    {{ $discount->exists ? 'Edit discount code' : 'New discount code' }}
                </h2>
                <p class="mt-1 text-sm text-gray-500">Codes apply to the plan invoice they are used on. Renewals bill at full price.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    @php
        $type = old('type', $discount->type ?? \App\Models\DiscountCode::TYPE_PERCENT);
        $value = old('value', $discount->exists
            ? ($discount->isPercent() ? $discount->value : number_format($discount->value / 100, 2, '.', ''))
            : '');
        $currency = $discount->currency ?: \App\Support\Format::currency();
    @endphp

    <div class="py-10">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $discount->exists ? route('admin.discounts.update', $discount) : route('admin.discounts.store') }}"
                  class="space-y-6 rounded-lg border border-gray-200 bg-white px-5 py-6 shadow-sm">
                @csrf
                @if ($discount->exists)
                    @method('PATCH')
                @endif

                @if ($errors->any())
                    <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="code" value="Code" />
                        <x-text-input id="code" name="code" type="text" class="mt-1 block w-full font-mono uppercase" :value="old('code', $discount->code)" placeholder="SUMMER20" required />
                        <x-input-error :messages="$errors->get('code')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="description" value="Description" />
                        <x-text-input id="description" name="description" type="text" class="mt-1 block w-full" :value="old('description', $discount->description)" placeholder="Optional internal note" />
                        <x-input-error :messages="$errors->get('description')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="type" value="Type" />
                        <select id="type" name="type"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                            <option value="percent" @selected($type === \App\Models\DiscountCode::TYPE_PERCENT)>Percentage off</option>
                            <option value="fixed" @selected($type === \App\Models\DiscountCode::TYPE_FIXED)>Fixed amount off</option>
                        </select>
                        <x-input-error :messages="$errors->get('type')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="value" value="Value (% or {{ $currency }})" />
                        <x-text-input id="value" name="value" type="number" step="0.01" min="0.01" class="mt-1 block w-full" :value="$value" required />
                        <p class="mt-1 text-xs text-gray-500">Percentage: 1–100. Fixed: amount in {{ $currency }}.</p>
                        <x-input-error :messages="$errors->get('value')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <x-input-label for="max_redemptions" value="Max uses" />
                        <x-text-input id="max_redemptions" name="max_redemptions" type="number" min="1" class="mt-1 block w-full"
                                      :value="old('max_redemptions', $discount->max_redemptions)" placeholder="Unlimited" />
                        <x-input-error :messages="$errors->get('max_redemptions')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="starts_at" value="Starts" />
                        <x-text-input id="starts_at" name="starts_at" type="date" class="mt-1 block w-full"
                                      :value="old('starts_at', $discount->starts_at?->format('Y-m-d'))" />
                        <x-input-error :messages="$errors->get('starts_at')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="expires_at" value="Expires" />
                        <x-text-input id="expires_at" name="expires_at" type="date" class="mt-1 block w-full"
                                      :value="old('expires_at', $discount->expires_at?->format('Y-m-d'))" />
                        <x-input-error :messages="$errors->get('expires_at')" class="mt-2" />
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="once_per_user" value="1"
                               @checked(old('once_per_user', $discount->once_per_user ?? true))
                               class="rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500">
                        Limit to one use per customer
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="is_active" value="1"
                               @checked(old('is_active', $discount->is_active ?? true))
                               class="rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500">
                        Code can be used at checkout
                    </label>
                </div>

                <div class="flex items-center gap-3 pt-1">
                    <x-primary-button>Save code</x-primary-button>
                    <a href="{{ route('admin.discounts.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
