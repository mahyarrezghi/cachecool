@php($tokens = [
    'ticket_number' => $ticket->numberLabel(),
    'ticket_subject' => $ticket->subject,
    'author' => $reply->authorName(),
    'date' => $reply->created_at->translatedFormat('M j, Y H:i'),
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">
        {{ \App\Support\EmailTemplates::text('ticket-replied', $forAdmin ? 'heading_admin' : 'heading', $tokens) }}
    </h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $tokens['ticket_number'] }} &middot; {{ $tokens['ticket_subject'] }}
    </p>

    <p style="margin: 0 0 16px;">
        {{ $tokens['author'] }} &middot; {{ $tokens['date'] }}
    </p>

    @if (trim($reply->message) !== '')
        <p style="white-space: pre-line; margin: 0 0 24px;">{{ \Illuminate\Support\Str::limit($reply->message, 2000) }}</p>
    @else
        <p style="margin: 0 0 24px; color: #6b7280;">{{ \App\Support\EmailTemplates::text('ticket-replied', 'empty_body', $tokens) }}</p>
    @endif

    <p style="margin-top: 24px;">
        <a href="{{ $url }}">{{ \App\Support\EmailTemplates::text('ticket-replied', $forAdmin ? 'button_admin' : 'button', $tokens) }}</a>
    </p>
</body>
</html>
