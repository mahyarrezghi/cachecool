<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Down for maintenance — {{ \App\Support\Branding::name() }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-gray-100 px-4 font-sans text-gray-900 antialiased">
    <main class="w-full max-w-md rounded-lg border border-gray-200 bg-white px-6 py-8 text-center shadow-sm">
        <p class="text-sm font-semibold uppercase tracking-wide text-brand-600">Maintenance</p>
        <h1 class="mt-2 text-xl font-semibold">We will be right back</h1>
        <p class="mt-2 text-sm text-gray-600">{{ \App\Support\Branding::name() }} is down for scheduled maintenance. Please check back shortly.</p>
    </main>
</body>
</html>
