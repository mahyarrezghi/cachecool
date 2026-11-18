<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">New support ticket</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $ticket->numberLabel() }} &middot; {{ $ticket->subject }}
    </p>

    <p style="margin: 0 0 16px;">
        {{ $ticket->user?->name ?? 'A customer' }}
        @if ($ticket->site)
            &middot; {{ $ticket->site->name }}
        @else
            &middot; Account / billing
        @endif
        &middot; {{ $ticket->created_at->format('M j, Y H:i') }}
    </p>

    <p style="white-space: pre-line; margin: 0 0 24px;">{{ \Illuminate\Support\Str::limit($ticket->message, 2000) }}</p>

    <p style="margin-top: 24px;">
        <a href="{{ $url }}">Open the ticket in the admin area</a>
    </p>
</body>
</html>
