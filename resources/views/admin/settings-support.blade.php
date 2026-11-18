<div class="rounded-lg border border-gray-200 bg-white shadow-sm">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Support</h3>
        <p class="mt-1 text-sm text-gray-500">Automatic closing for answered support tickets.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.support.update') }}" class="space-y-5 px-5 py-5">
        @csrf
        @method('PATCH')

        <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
            <input type="checkbox" name="ticket_auto_close_enabled" value="1"
                   @checked(old('ticket_auto_close_enabled', $ticketAutoCloseEnabled))
                   class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">Auto-close answered tickets</span>
                <span class="mt-0.5 block text-xs text-gray-500">
                    Only answered tickets that already received an admin reply are closed. Tickets waiting for a reply are left alone.
                </span>
            </span>
        </label>

        <div class="max-w-xs">
            <x-input-label for="ticket_auto_close_days" value="Close after (days of inactivity)" />
            <x-text-input id="ticket_auto_close_days" name="ticket_auto_close_days" type="number" min="1" max="90"
                          class="mt-1 block w-full" :value="old('ticket_auto_close_days', $ticketAutoCloseDays)" required />
            <x-input-error :messages="$errors->get('ticket_auto_close_days')" class="mt-2" />
        </div>

        <p class="text-xs text-gray-500">
            The daily job runs from
            <a href="{{ route('admin.settings.edit').'#maintenance' }}" class="rounded font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Maintenance</a>
            using the “Auto-close tickets” cron task. Schedule it in cPanel for this setting to take effect.
        </p>

        <div class="pt-1">
            <x-primary-button>Save support settings</x-primary-button>
        </div>
    </form>
</div>
