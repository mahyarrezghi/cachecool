<x-app-layout>
    <x-slot name="title">{{ $plan->exists ? 'Edit plan' : 'New plan' }}</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    {{ $plan->exists ? 'Edit plan' : 'New plan' }}
                </h2>
                <p class="mt-1 text-sm text-gray-500">Limits apply across every website owned by the customer.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    @php
        $selectedFeatures = old('features', is_array($plan->features) ? implode("\n", $plan->features) : '');
        $price = old('price', $plan->exists ? number_format($plan->price_cents / 100, 2, '.', '') : '0.00');
        $yearlyPrice = old('yearly_price', $plan->yearly_price_cents !== null ? number_format($plan->yearly_price_cents / 100, 2, '.', '') : '');
    @endphp

    <div class="py-10">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}"
                  class="space-y-6 rounded-lg border border-gray-200 bg-white px-5 py-6 shadow-xs">
                @csrf
                @if ($plan->exists)
                    @method('PATCH')
                @endif

                @if ($errors->any())
                    <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="name" value="Name" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $plan->name)" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="slug" value="Slug" />
                        <x-text-input id="slug" name="slug" type="text" class="mt-1 block w-full" :value="old('slug', $plan->slug)" placeholder="Auto from name" />
                        <x-input-error :messages="$errors->get('slug')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="description" value="Short description" />
                    <x-text-input id="description" name="description" type="text" class="mt-1 block w-full" :value="old('description', $plan->description)" />
                    <x-input-error :messages="$errors->get('description')" class="mt-2" />
                </div>

                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <x-input-label for="price" value="Monthly price ({{ \App\Support\Format::currency() }})" />
                        <x-text-input id="price" name="price" type="number" step="0.01" min="0" class="mt-1 block w-full" :value="$price" required />
                        <x-input-error :messages="$errors->get('price')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="yearly_price" value="Yearly price ({{ \App\Support\Format::currency() }})" />
                        <x-text-input id="yearly_price" name="yearly_price" type="number" step="0.01" min="0" class="mt-1 block w-full"
                                      :value="$yearlyPrice" placeholder="Not offered" />
                        <x-input-error :messages="$errors->get('yearly_price')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="max_sites" value="Max websites" />
                        <x-text-input id="max_sites" name="max_sites" type="number" min="1" class="mt-1 block w-full"
                                      :value="old('max_sites', $plan->max_sites)" placeholder="Unlimited" />
                        <x-input-error :messages="$errors->get('max_sites')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="sort_order" value="Sort order" />
                        <x-text-input id="sort_order" name="sort_order" type="number" min="0" class="mt-1 block w-full"
                                      :value="old('sort_order', $plan->sort_order ?? 0)" />
                        <x-input-error :messages="$errors->get('sort_order')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <x-input-label for="storage_mb" value="Website storage (MB)" />
                        <x-text-input id="storage_mb" name="storage_mb" type="number" min="0" class="mt-1 block w-full"
                                      :value="old('storage_mb', $plan->storage_mb)" placeholder="Fallback default" />
                        <x-input-error :messages="$errors->get('storage_mb')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="ticket_storage_mb" value="Ticket storage (MB)" />
                        <x-text-input id="ticket_storage_mb" name="ticket_storage_mb" type="number" min="0" class="mt-1 block w-full"
                                      :value="old('ticket_storage_mb', $plan->ticket_storage_mb)" placeholder="Fallback default" />
                        <x-input-error :messages="$errors->get('ticket_storage_mb')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="max_open_tickets" value="Max open tickets" />
                        <x-text-input id="max_open_tickets" name="max_open_tickets" type="number" min="1" class="mt-1 block w-full"
                                      :value="old('max_open_tickets', $plan->max_open_tickets)" placeholder="Fallback default" />
                        <x-input-error :messages="$errors->get('max_open_tickets')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="features" value="Features (one per line)" />
                    <textarea id="features" name="features" rows="5"
                              class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ $selectedFeatures }}</textarea>
                    <x-input-error :messages="$errors->get('features')" class="mt-2" />
                </div>

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="custom_domain" value="1"
                               @checked(old('custom_domain', $plan->custom_domain))
                               class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                        Includes custom domains
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="is_active" value="1"
                               @checked(old('is_active', $plan->is_active ?? true))
                               class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                        Visible on pricing and billing pages
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="is_default" value="1"
                               @checked(old('is_default', $plan->is_default))
                               class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                        Default plan for new accounts
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="yearly_only" value="1"
                               @checked(old('yearly_only', $plan->yearly_only))
                               class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                        Yearly billing only (hide the monthly option, requires a yearly price)
                    </label>
                </div>

                <div class="flex items-center gap-3 pt-1">
                    <x-primary-button>Save plan</x-primary-button>
                    <a href="{{ route('admin.plans.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
