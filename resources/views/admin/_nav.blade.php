@php
    $items = [
        ['route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'label' => 'Overview'],
        ['route' => 'admin.sites.index', 'pattern' => 'admin.sites.*', 'label' => 'All sites'],
        ['route' => 'admin.users.index', 'pattern' => 'admin.users.*', 'label' => 'Users'],
        ['route' => 'admin.plans.index', 'pattern' => 'admin.plans.*', 'label' => 'Plans'],
        ['route' => 'admin.billing.index', 'pattern' => 'admin.billing.*', 'label' => 'Billing'],
        ['route' => 'admin.templates.index', 'pattern' => 'admin.templates.*', 'label' => 'Templates'],
        ['route' => 'admin.settings.edit', 'pattern' => 'admin.settings.*', 'label' => 'Settings'],
    ];
@endphp

<div class="flex flex-wrap items-center gap-1 text-sm">
    @foreach ($items as $item)
        @php($active = request()->routeIs($item['pattern']))
        <a href="{{ route($item['route']) }}"
           @if ($active) aria-current="page" @endif
           class="inline-flex min-h-[36px] items-center rounded-md px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $active ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
            {{ $item['label'] }}
        </a>
    @endforeach
    <a href="{{ route('sites.index') }}"
       class="inline-flex min-h-[36px] items-center rounded-md px-3 py-1.5 text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
        My websites
    </a>
</div>
