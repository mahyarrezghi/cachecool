<x-app-layout>
    <x-slot name="title">Verify your email</x-slot>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Verify your email</h2>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <div class="rounded-lg border border-gray-200 bg-white px-6 py-6 shadow-sm">
                @if (session('status') === 'verification-link-sent')
                    <p class="mb-4 text-sm font-medium text-green-700">A new verification link has been sent to your email address.</p>
                @endif

                <p class="text-sm leading-6 text-gray-600">
                    We sent a verification link to <span class="font-medium text-gray-900">{{ auth()->user()->email }}</span>.
                    Open it to confirm your email address. You can keep using the app while it is unverified.
                </p>

                <form method="POST" action="{{ route('verification.send') }}" class="mt-5">
                    @csrf
                    <x-primary-button>Resend verification email</x-primary-button>
                </form>

                <p class="mt-4 text-xs text-gray-500">
                    Wrong address? Update it from your <a href="{{ route('profile.edit') }}" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700">profile</a>.
                </p>
            </div>
        </div>
    </div>
</x-app-layout>
