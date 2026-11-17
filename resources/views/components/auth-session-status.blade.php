@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-green-700']) }} role="status" aria-live="polite">
        {{ $status }}
    </div>
@endif
