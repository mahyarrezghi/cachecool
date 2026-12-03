<x-guest-layout>
    <form method="POST" action="{{ route('register') }}">
        @csrf

        <!-- Name -->
        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <!-- Email Address -->
        <div class="mt-4">
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />

            <x-text-input id="password_confirmation" class="block mt-1 w-full"
                            type="password"
                            name="password_confirmation" required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        @if ($termsVersion)
            <div class="mt-4">
                <label class="flex items-start gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="accept_terms" value="1" @checked(old('accept_terms'))
                           class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                    <span>
                        I agree to the
                        <a href="{{ route('legal.terms') }}" class="rounded font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Terms of Service</a>
                        and
                        <a href="{{ route('legal.privacy') }}" class="rounded font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Privacy Policy</a>.
                    </span>
                </label>
                <x-input-error :messages="$errors->get('accept_terms')" class="mt-2" />
            </div>
        @endif

        <div class="flex items-center justify-end mt-4">
            <a class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-brand-500" href="{{ route('login') }}">
                {{ __('Already registered?') }}
            </a>

            <x-primary-button class="ms-4">
                {{ __('Register') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
