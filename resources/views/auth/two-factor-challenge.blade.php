<x-guest-layout>
    <div class="space-y-4">
        <div>
            <h1 class="text-lg font-semibold text-gray-900">Two-factor authentication</h1>
            <p class="mt-1 text-sm text-gray-600">Enter the code from your authenticator app for {{ $email }}.</p>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-4">
            @csrf

            <div>
                <x-input-label for="code" value="Authentication code" />
                <x-text-input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
                              class="mt-1 block w-full" autofocus />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>

            <div class="border-t border-gray-100 pt-4">
                <x-input-label for="recovery_code" value="Or use a recovery code" />
                <x-text-input id="recovery_code" name="recovery_code" type="text" autocomplete="off"
                              class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
            </div>

            <x-primary-button>Verify</x-primary-button>
        </form>

        <p class="text-xs text-gray-500">Each recovery code works once. Keep them somewhere safe.</p>
    </div>
</x-guest-layout>
