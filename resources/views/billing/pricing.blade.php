<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plans — {{ \App\Support\Branding::name() }}</title>


    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans text-gray-900 antialiased">
    <div class="min-h-screen bg-gray-100">
        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="flex items-center gap-2">
                    @if ($logo = \App\Support\Branding::logoUrl())
                        <img src="{{ $logo }}" alt="{{ \App\Support\Branding::name() }}" class="h-8 w-auto max-w-[10rem] object-contain">
                    @else
                        <span class="text-lg font-bold tracking-tight text-gray-900">{{ \App\Support\Branding::name() }}</span>
                    @endif
                </a>
                <div class="flex items-center gap-3 text-sm">
                    @auth
                        <a href="{{ route('billing.index') }}" class="rounded font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">Billing</a>
                    @else
                        <a href="{{ route('login') }}" class="text-gray-600 hover:text-gray-900">Log in</a>
                        <a href="{{ route('register') }}" class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-3 py-1.5 font-medium text-white hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Sign up</a>
                    @endauth
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8">
            <div class="text-center">
                <h1 class="text-3xl font-semibold tracking-tight text-gray-900">Simple plans for your website</h1>
                <p class="mt-3 text-gray-600">Start free on a subdomain. Upgrade when you need a custom domain or more websites.</p>
            </div>

            <div class="mt-10">
                @include('billing._plans', ['currentPlan' => null, 'mode' => 'public'])
            </div>
        </main>
    </div>
</body>
</html>
