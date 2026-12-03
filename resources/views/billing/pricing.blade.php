@php
    $faqs = [
        [
            'question' => 'Do I need a credit card to start?',
            'answer' => 'No. The Free plan gives you one website on a subdomain and does not ask for payment details. You only pay when you choose a paid plan.',
        ],
        [
            'question' => 'Can I use my own domain?',
            'answer' => 'Yes, on any paid plan. Add the domain in your dashboard, point one DNS record at us and verify it. We handle the rest.',
        ],
        [
            'question' => 'Can I change plan later?',
            'answer' => 'Yes. Upgrades start once payment is confirmed, and you can move back to the Free plan at any time from Billing.',
        ],
        [
            'question' => 'What happens if I cancel?',
            'answer' => 'Your plan stays active until the end of the period you have paid for. After that the account falls back to the Free plan, and sites or domains beyond the free limits go offline.',
        ],
        [
            'question' => 'Can I take my website with me?',
            'answer' => 'Yes. Every template is a set of standard website files, and you can download your content from your profile at any time.',
        ],
    ];

    $included = [
        ['The full template library', 'Finished designs for local businesses, studios and shops. Swap template whenever you like.'],
        ['The field editor', 'Change text, images and links. No code and no page builder.'],
        ['Contact forms', 'Submissions land in your inbox and stay in your dashboard.'],
        ['Fast, cached hosting', 'Pages are prepared once and served as lightweight files.'],
        ['SEO controls', 'Set the title, description, social image and noindex flag on every page.'],
        ['Your content, exportable', 'Download your site content from your profile whenever you need it.'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plans and pricing — {{ \App\Support\Branding::name() }}</title>
    <meta name="description" content="Start free on a subdomain. Upgrade when you need a custom domain, more websites or more storage. Every plan includes the templates, the editor and contact forms.">
    <link rel="canonical" href="{{ route('pricing') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Plans and pricing — {{ \App\Support\Branding::name() }}">
    <meta property="og:description" content="Start free on a subdomain. Upgrade when you need a custom domain, more websites or more storage.">
    <meta property="og:url" content="{{ route('pricing') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans text-gray-900 antialiased">
    <div class="flex min-h-screen flex-col bg-white">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-gray-900 focus:shadow-lg">
            Skip to content
        </a>

        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="flex items-center gap-2 rounded-md focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    @if ($logo = \App\Support\Branding::logoUrl())
                        <img src="{{ $logo }}" alt="{{ \App\Support\Branding::name() }}" class="h-8 w-auto max-w-[10rem] object-contain">
                    @else
                        <span class="text-lg font-bold tracking-tight text-gray-900">{{ \App\Support\Branding::name() }}</span>
                    @endif
                </a>
                <div class="flex items-center gap-3 text-sm">
                    @auth
                        <a href="{{ route('billing.index') }}" class="rounded font-medium text-brand-600 underline decoration-brand-300 underline-offset-2 hover:text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Billing</a>
                    @else
                        <a href="{{ route('login') }}" class="rounded text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Log in</a>
                        <a href="{{ route('register') }}" class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-3 py-1.5 font-medium text-white hover:bg-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">Sign up</a>
                    @endauth
                </div>
            </div>
        </header>

        <main id="main-content" class="flex-1">
            <section class="bg-brand-50" aria-labelledby="pricing-title">
                <div class="mx-auto max-w-6xl px-4 py-14 text-center sm:px-6 lg:px-8 lg:py-16">
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-brand-700">Pricing</p>
                    <h1 id="pricing-title" class="mx-auto mt-3 max-w-2xl text-3xl font-semibold tracking-tight text-gray-900 sm:text-4xl">
                        Start free. Upgrade when you need your own domain.
                    </h1>
                    <p class="mx-auto mt-4 max-w-2xl text-base leading-relaxed text-gray-600">
                        Every plan includes the template library, the field editor, contact forms and fast hosting.
                        Paid plans add a custom domain, more websites and more storage.
                    </p>
                    <ul class="mt-6 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-gray-600">
                        <li class="flex items-center gap-2">
                            <span class="text-brand-600" aria-hidden="true">&check;</span>
                            No credit card to start
                        </li>
                        <li class="flex items-center gap-2">
                            <span class="text-brand-600" aria-hidden="true">&check;</span>
                            Change or cancel anytime
                        </li>
                        <li class="flex items-center gap-2">
                            <span class="text-brand-600" aria-hidden="true">&check;</span>
                            Your content is yours to export
                        </li>
                    </ul>
                </div>
            </section>

            <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8" aria-label="Plans">
                @include('billing._plans', ['currentPlan' => null, 'mode' => 'public', 'headingLevel' => 2])
            </section>

            <section class="border-y border-gray-100 bg-gray-50" aria-labelledby="included-title">
                <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
                    <h2 id="included-title" class="text-2xl font-semibold tracking-tight text-gray-900">Every plan includes</h2>
                    <p class="mt-2 max-w-2xl text-gray-600">The plans differ by limits: websites, custom domains and storage.</p>
                    <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($included as [$title, $body])
                            <li class="rounded-xl border border-gray-200 bg-white p-5">
                                <p class="flex items-center gap-2 font-semibold text-gray-900">
                                    <span class="text-brand-600" aria-hidden="true">&check;</span>
                                    {{ $title }}
                                </p>
                                <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $body }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section class="mx-auto max-w-3xl px-4 py-14 sm:px-6 lg:px-8" aria-labelledby="faq-title">
                <h2 id="faq-title" class="text-2xl font-semibold tracking-tight text-gray-900">Before you start.</h2>
                <p class="mt-2 text-gray-600">Short answers to the things people ask first.</p>
                <div class="mt-8 divide-y divide-gray-200 border-y border-gray-200">
                    @foreach ($faqs as $faq)
                        <details class="group py-4">
                            <summary class="flex cursor-pointer items-center justify-between gap-4 rounded text-base font-medium text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">
                                {{ $faq['question'] }}
                                <span class="text-xl leading-none text-gray-400 transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 pr-8 text-sm leading-relaxed text-gray-600">{{ $faq['answer'] }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        </main>

        <footer class="border-t border-gray-200 bg-white">
            <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-5 text-sm text-gray-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                <p>
                    &copy; {{ now()->year }}
                    <a href="{{ route('home') }}" class="rounded-md font-medium text-gray-600 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">{{ \App\Support\Branding::name() }}</a>
                </p>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                    <a href="{{ route('legal.terms') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Terms</a>
                    <a href="{{ route('legal.privacy') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Privacy</a>
                    <a href="{{ route('legal.cookies') }}" class="rounded hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cookies</a>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
