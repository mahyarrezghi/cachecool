<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php($pageTitle = isset($title) ? trim(strip_tags((string) $title)) : '')
        <title>{{ $pageTitle !== '' ? $pageTitle.' — '.\App\Support\Branding::name() : \App\Support\Branding::name() }}</title>

        <!-- Fonts -->

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="flex min-h-screen flex-col bg-gray-100">
            <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-gray-900 focus:shadow-lg">
                Skip to content
            </a>

            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            @auth
                @if (! auth()->user()->hasVerifiedEmail() && ! request()->routeIs('verification.notice'))
                    <div class="border-b border-amber-200 bg-amber-50">
                        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm text-amber-800 sm:px-6 lg:px-8">
                            <p>Your email address is not verified. Verify it to secure account recovery.</p>
                            <a href="{{ route('verification.notice') }}" class="rounded font-medium underline underline-offset-2 hover:text-amber-950 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-amber-500">Resend link</a>
                        </div>
                    </div>
                @endif

                <x-billing-banner />
            @endauth

            <!-- Page Content -->
            <main id="main-content" class="flex-1">
                {{ $slot }}
            </main>

            <footer class="border-t border-gray-200 bg-white">
                <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-5 text-sm text-gray-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <p>
                        &copy; {{ now()->year }}
                        <a href="{{ route('home') }}"
                           class="rounded-md font-medium text-gray-600 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">{{ \App\Support\Branding::name() }}</a>
                    </p>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                        <a href="{{ route('legal.terms') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Terms</a>
                        <a href="{{ route('legal.privacy') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Privacy</a>
                        <a href="{{ route('legal.cookies') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cookies</a>
                    </div>
                </div>
            </footer>
        </div>
        <x-confirm-dialog />
        @stack('scripts')
    </body>
</html>
