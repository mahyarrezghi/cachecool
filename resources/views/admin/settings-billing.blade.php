<div class="rounded-lg border border-gray-200 bg-white shadow-sm">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Billing</h3>
        <p class="mt-1 text-sm text-gray-500">Grace period, renewal reminders and payment instructions.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.billing.update') }}" class="space-y-5 px-5 py-5">
        @csrf
        @method('PATCH')

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="billing_grace_days" value="Grace period (days)" />
                <x-text-input id="billing_grace_days" name="billing_grace_days" type="number" min="0" max="90"
                              class="mt-1 block w-full" :value="old('billing_grace_days', $billingGraceDays)" required />
                <p class="mt-1 text-xs text-gray-500">Paid features stay active this long after the plan ends.</p>
                <x-input-error :messages="$errors->get('billing_grace_days')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="billing_reminder_days" value="Renewal reminder (days before end)" />
                <x-text-input id="billing_reminder_days" name="billing_reminder_days" type="number" min="0" max="90"
                              class="mt-1 block w-full" :value="old('billing_reminder_days', $billingReminderDays)" required />
                <p class="mt-1 text-xs text-gray-500">Reminder emails are sent once by the billing sync cron.</p>
                <x-input-error :messages="$errors->get('billing_reminder_days')" class="mt-2" />
            </div>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="billing_tax_percent" value="Tax rate (%)" />
                <x-text-input id="billing_tax_percent" name="billing_tax_percent" type="number" step="0.01" min="0" max="100"
                              class="mt-1 block w-full" :value="old('billing_tax_percent', $billingTaxPercent)" required />
                <p class="mt-1 text-xs text-gray-500">Added on top of plan prices and stored on each invoice.</p>
                <x-input-error :messages="$errors->get('billing_tax_percent')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="billing_company" value="Company name on invoices" />
                <x-text-input id="billing_company" name="billing_company" type="text" class="mt-1 block w-full"
                              :value="old('billing_company', $billingCompany)" placeholder="{{ \App\Support\Branding::name() }}" />
                <x-input-error :messages="$errors->get('billing_company')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="billing_instructions" value="Payment instructions" />
            <textarea id="billing_instructions" name="billing_instructions" rows="6"
                      class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                      placeholder="Bank name, account number, transfer reference format...">{{ old('billing_instructions', $billingInstructions) }}</textarea>
            <p class="mt-1 text-xs text-gray-500">Shown to customers with a pending invoice when manual payments are enabled. Payments are confirmed under Admin → Billing.</p>
            <x-input-error :messages="$errors->get('billing_instructions')" class="mt-2" />
        </div>

        <div class="pt-1">
            <x-primary-button>Save billing settings</x-primary-button>
        </div>
    </form>
</div>

<div class="mt-6 rounded-lg border border-gray-200 bg-white shadow-sm">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Payment methods</h3>
        <p class="mt-1 text-sm text-gray-500">Enable the methods customers can use to pay for a plan. Disabling a method hides it from checkout.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.payments.update') }}" class="space-y-3 px-5 py-5">
        @csrf
        @method('PATCH')

        @foreach ($paymentMethods as $key => $method)
            <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
                <input type="checkbox" name="methods[]" value="{{ $key }}" @checked($method['enabled'])
                       class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                <span>
                    <span class="block text-sm font-medium text-gray-900">{{ $method['label'] }}</span>
                    <span class="mt-0.5 block text-xs text-gray-500">{{ $method['description'] }}</span>
                </span>
            </label>
        @endforeach

        <p role="note" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
            Enabling the sandbox lets any customer activate a plan without a real payment. Use it for testing only.
        </p>

        <p class="text-xs text-gray-500">If every method is disabled, customers cannot start a new plan payment.</p>

        <div class="pt-1">
            <x-primary-button>Save payment methods</x-primary-button>
        </div>
    </form>
</div>
