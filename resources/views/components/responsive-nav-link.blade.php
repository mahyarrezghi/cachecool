@props(['active'])

@php
$classes = ($active ?? false)
            ? 'flex min-h-[44px] w-full items-center border-l-4 border-brand-400 bg-brand-50 ps-3 pe-4 py-2 text-start text-base font-medium text-brand-700 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500 transition duration-150 ease-in-out'
            : 'flex min-h-[44px] w-full items-center border-l-4 border-transparent ps-3 pe-4 py-2 text-start text-base font-medium text-gray-600 hover:border-gray-300 hover:bg-gray-50 hover:text-gray-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
