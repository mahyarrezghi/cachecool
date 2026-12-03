<x-legal-layout>
    <header class="space-y-2 border-b border-gray-100 pb-4">
        <h1 class="text-2xl font-semibold tracking-tight text-gray-900">Review and accept the terms</h1>
        <p>Version {{ $version }} · effective {{ $effectiveDate }}</p>
    </header>

    <p>Before continuing, review the <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700">Terms of Service</a> and <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="font-medium text-brand-600 underline underline-offset-2 hover:text-brand-700">Privacy Policy</a>.</p>

    <form method="POST" action="{{ route('terms.accept.store') }}" class="space-y-4 border-t border-gray-100 pt-5">
        @csrf

        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="accept_terms" value="1" @checked(old('accept_terms'))
                   class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
            <span>I accept the Terms of Service and Privacy Policy.</span>
        </label>
        <x-input-error :messages="$errors->get('accept_terms')" />

        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>Accept and continue</x-primary-button>
        </div>
    </form>

    <form method="POST" action="{{ route('logout', [], false) }}">
        @csrf
        <x-secondary-button type="submit">Sign out</x-secondary-button>
    </form>
</x-legal-layout>
