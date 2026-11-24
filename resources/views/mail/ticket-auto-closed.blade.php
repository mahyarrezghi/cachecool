@php($tokens = [
    'ticket_number' => $ticket->numberLabel(),
    'ticket_subject' => $ticket->subject,
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('ticket-auto-closed', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $tokens['ticket_number'] }} &middot; {{ $tokens['ticket_subject'] }}
    </p>

    <p style="margin: 0 0 24px;">
        {!! \App\Support\EmailTemplates::html('ticket-auto-closed', 'body', $tokens) !!}
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('support.show', $ticket) }}">{{ \App\Support\EmailTemplates::text('ticket-auto-closed', 'button', $tokens) }}</a>
    </p>
</body>
</html>
