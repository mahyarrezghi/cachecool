<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Support\Branding::name() }}</title>

        <!-- Fonts -->

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gray-100">
            <div>
                <a href="/" class="flex items-center gap-2 rounded-md focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    @if ($logo = \App\Support\Branding::logoUrl())
                        <img src="{{ $logo }}" alt="{{ \App\Support\Branding::name() }}" class="h-10 w-auto max-w-[12rem] object-contain">
                    @else
                        <span class="text-2xl font-bold tracking-tight text-gray-800">{{ \App\Support\Branding::name() }}</span>
                    @endif
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-6 px-6 py-4 bg-white shadow-md overflow-hidden sm:rounded-lg">
                {{ $slot }}
            </div>

            <div class="mt-6 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs text-gray-500">
                <a href="{{ route('legal.terms') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Terms</a>
                <a href="{{ route('legal.privacy') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Privacy</a>
                <a href="{{ route('legal.cookies') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cookies</a>
            </div>
        </div>
    </body>
</html>
