<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">
        {{ $forAdmin ? 'New customer reply' : 'Support replied to your ticket' }}
    </h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $ticket->numberLabel() }} &middot; {{ $ticket->subject }}
    </p>

    <p style="margin: 0 0 16px;">
        {{ $reply->authorName() }} &middot; {{ $reply->created_at->format('M j, Y H:i') }}
    </p>

    @if (trim($reply->message) !== '')
        <p style="white-space: pre-line; margin: 0 0 24px;">{{ \Illuminate\Support\Str::limit($reply->message, 2000) }}</p>
    @else
        <p style="margin: 0 0 24px; color: #6b7280;">A file was attached to this reply.</p>
    @endif

    <p style="margin-top: 24px;">
        <a href="{{ $url }}">{{ $forAdmin ? 'Open the ticket in the admin area' : 'View the ticket' }}</a>
    </p>
</body>
</html>
