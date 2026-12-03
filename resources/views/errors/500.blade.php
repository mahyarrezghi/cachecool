<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Something went wrong — {{ \App\Support\Branding::name() }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-gray-100 px-4 font-sans text-gray-900 antialiased">
    <main class="w-full max-w-md rounded-lg border border-gray-200 bg-white px-6 py-8 text-center shadow-xs">
        <p class="text-sm font-semibold uppercase tracking-wide text-brand-600">500</p>
        <h1 class="mt-2 text-xl font-semibold">Something went wrong</h1>
        <p class="mt-2 text-sm text-gray-600">We could not complete that request. Please try again in a moment.</p>
        <a href="{{ url('/') }}" class="mt-6 inline-flex items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
            Go to {{ \App\Support\Branding::name() }}
        </a>
    </main>
</body>
</html>
