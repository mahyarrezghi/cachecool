@props(['draft' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Support\Branding::name() }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="flex min-h-screen flex-col bg-gray-50">
            <header class="border-b border-gray-200 bg-white">
                <div class="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-8">
                    <a href="{{ route('home') }}" class="flex items-center gap-2 rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        @if ($logo = \App\Support\Branding::logoUrl())
                            <img src="{{ $logo }}" alt="{{ \App\Support\Branding::name() }}" class="h-8 w-auto max-w-[10rem] object-contain">
                        @endif
                        <span class="text-lg font-bold tracking-tight text-gray-900">{{ \App\Support\Branding::name() }}</span>
                    </a>

                    <nav class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-gray-600">
                        <a href="{{ route('legal.terms') }}" class="rounded hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Terms</a>
                        <a href="{{ route('legal.privacy') }}" class="rounded hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Privacy</a>
                        <a href="{{ route('legal.cookies') }}" class="rounded hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Cookies</a>
                        @auth
                            <a href="{{ route('dashboard') }}" class="rounded font-medium text-brand-600 hover:text-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Dashboard</a>
                        @else
                            <a href="{{ route('login') }}" class="rounded font-medium text-brand-600 hover:text-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Sign in</a>
                        @endauth
                    </nav>
                </div>
            </header>

            <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-10 sm:px-6 lg:px-8">
                @if ($draft)
                    <div role="status" class="mb-6 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        This is draft legal copy pending review. Do not rely on it until it has been reviewed and published.
                    </div>
                @endif

                <article class="max-w-none space-y-5 rounded-lg border border-gray-200 bg-white px-6 py-8 text-sm leading-6 text-gray-700 shadow-sm sm:px-8">
                    {{ $slot }}
                </article>
            </main>

            <footer class="border-t border-gray-200 bg-white">
                <div class="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 py-5 text-xs text-gray-500 sm:px-6 lg:px-8">
                    <p>&copy; {{ now()->year }} {{ \App\Support\Branding::name() }}</p>
                    <div class="flex gap-4">
                        <a href="{{ route('legal.terms') }}" class="rounded hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Terms</a>
                        <a href="{{ route('legal.privacy') }}" class="rounded hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Privacy</a>
                        <a href="{{ route('legal.cookies') }}" class="rounded hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Cookies</a>
                    </div>
                </div>
            </footer>
        </div>
    </body>
</html>
