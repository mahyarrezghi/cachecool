@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800']) }} role="status" aria-live="polite">
        {{ $status }}
    </div>
@endif
