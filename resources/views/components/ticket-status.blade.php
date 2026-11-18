@props(['status'])

@php
    $label = \App\Models\Ticket::statuses()[$status] ?? $status;
    $classes = match ($status) {
        \App\Models\Ticket::STATUS_ANSWERED => 'bg-blue-50 text-blue-700',
        \App\Models\Ticket::STATUS_IN_PROGRESS => 'bg-amber-50 text-amber-700',
        \App\Models\Ticket::STATUS_CLOSED => 'bg-gray-100 text-gray-600',
        default => 'bg-brand-50 text-brand-700',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium '.$classes]) }}>
    {{ $label }}
</span>
