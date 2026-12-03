@php
    $ticketUnread = \App\Models\Ticket::unreadForAdmin();
    $domainOrdersAwaiting = \App\Models\DomainOrder::query()->where('status', \App\Models\DomainOrder::STATUS_PAID)->count();
    $items = [
        ['route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'label' => 'Overview'],
        ['route' => 'admin.sites.index', 'pattern' => 'admin.sites.*', 'label' => 'All sites'],
        ['route' => 'admin.domains.index', 'pattern' => 'admin.domains.*', 'label' => 'Domains'],
        ['route' => 'admin.domain-orders.index', 'pattern' => 'admin.domain-orders.*', 'label' => 'Domain orders', 'badge' => $domainOrdersAwaiting],
        ['route' => 'admin.users.index', 'pattern' => 'admin.users.*', 'label' => 'Users'],
        ['route' => 'admin.tickets.index', 'pattern' => 'admin.tickets.*', 'label' => 'Tickets', 'badge' => $ticketUnread],
        ['route' => 'admin.plans.index', 'pattern' => 'admin.plans.*', 'label' => 'Plans'],
        ['route' => 'admin.discounts.index', 'pattern' => 'admin.discounts.*', 'label' => 'Discounts'],
        ['route' => 'admin.billing.index', 'pattern' => 'admin.billing.*', 'label' => 'Billing'],
        ['route' => 'admin.activity.index', 'pattern' => 'admin.activity.*', 'label' => 'Activity'],
        ['route' => 'admin.templates.index', 'pattern' => 'admin.templates.*', 'label' => 'Templates'],
        ['route' => 'admin.emails.index', 'pattern' => 'admin.emails.*', 'label' => 'Emails'],
        ['route' => 'admin.settings.edit', 'pattern' => 'admin.settings.*', 'label' => 'Settings'],
    ];
@endphp

<div class="-mx-4 flex snap-x gap-1 overflow-x-auto px-4 pb-1 text-sm sm:mx-0 sm:px-0 lg:flex-wrap lg:overflow-visible">
    @foreach ($items as $item)
        @php($active = request()->routeIs($item['pattern']))
        <a href="{{ route($item['route']) }}"
           @if ($active) aria-current="page" @endif
           class="inline-flex min-h-[44px] shrink-0 snap-start items-center whitespace-nowrap rounded-md px-3 py-1.5 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $active ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
            {{ $item['label'] }}
            @if (($item['badge'] ?? 0) > 0)
                <span class="ms-1.5 inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-brand-600 px-1.5 py-0.5 text-xs font-semibold text-white">{{ $item['badge'] }}</span>
            @endif
        </a>
    @endforeach
    <a href="{{ route('sites.index') }}"
       class="inline-flex min-h-[44px] shrink-0 snap-start items-center whitespace-nowrap rounded-md px-3 py-1.5 text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
        My websites
    </a>
</div>
