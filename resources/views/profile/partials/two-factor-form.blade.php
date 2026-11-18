<section class="space-y-5">
    <header>
        <h2 class="text-lg font-medium text-gray-900">Two-factor authentication</h2>
        <p class="mt-1 text-sm text-gray-600">
            Add a second step at sign-in using an authenticator app. Two-factor authentication is optional.
        </p>
    </header>

    @if (session('two_factor_recovery_codes'))
        <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900">
            <p class="font-semibold">Save these recovery codes now. They will not be shown again.</p>
            <div class="mt-3 grid gap-1 font-mono text-xs sm:grid-cols-2">
                @foreach (session('two_factor_recovery_codes') as $recoveryCode)
                    <code>{{ $recoveryCode }}</code>
                @endforeach
            </div>
        </div>
    @endif

    @if ($twoFactorEnabled)
        <div role="status" class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            Two-factor authentication is enabled.
        </div>

        <form method="POST" action="{{ route('two-factor.disable') }}" class="max-w-md space-y-3">
            @csrf
            @method('DELETE')

            <div>
                <x-input-label for="disable_two_factor_password" value="Confirm your password to disable" />
                <x-text-input id="disable_two_factor_password" name="password" type="password" class="mt-1 block w-full"
                              autocomplete="current-password" required />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <x-danger-button>Disable two-factor authentication</x-danger-button>
        </form>
    @elseif ($twoFactorPending)
        <div class="space-y-4">
            <p class="text-sm text-gray-600">Scan this QR code with Google Authenticator, 1Password, Authy, or a similar app.</p>

            <div class="w-fit rounded-md border border-gray-200 bg-white p-3">
                {!! $twoFactorQrCode !!}
            </div>

            <p class="text-sm text-gray-600">
                Cannot scan? Enter this setup key manually:
                <code class="mt-1 block break-all rounded bg-gray-100 px-2 py-1 text-xs text-gray-800">{{ $twoFactorSecret }}</code>
            </p>

            <form method="POST" action="{{ route('two-factor.confirm') }}" class="max-w-md space-y-3">
                @csrf

                <div>
                    <x-input-label for="two_factor_code" value="6-digit code" />
                    <x-text-input id="two_factor_code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
                                  class="mt-1 block w-full" required autofocus />
                    <x-input-error :messages="$errors->get('code')" class="mt-2" />
                </div>

                <x-primary-button>Confirm and enable</x-primary-button>
            </form>

            <form method="POST" action="{{ route('two-factor.cancel') }}">
                @csrf
                <x-secondary-button type="submit">Cancel setup</x-secondary-button>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('two-factor.enable') }}">
            @csrf
            <x-primary-button>Enable two-factor authentication</x-primary-button>
        </form>
    @endif

    <x-input-error :messages="$errors->get('two_factor')" />
</section>
