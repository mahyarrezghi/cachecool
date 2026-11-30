@php($tokens = [
    'ticket_number' => $ticket->numberLabel(),
    'ticket_subject' => $ticket->subject,
    'customer_name' => $ticket->user?->name ?? 'A customer',
    'site_name' => $ticket->site?->name ?? 'Account / billing',
    'date' => $ticket->created_at->translatedFormat('M j, Y H:i'),
])
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">{{ \App\Support\EmailTemplates::text('ticket-opened', 'heading', $tokens) }}</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $tokens['ticket_number'] }} &middot; {{ $tokens['ticket_subject'] }}
    </p>

    <p style="margin: 0 0 16px;">
        {{ $tokens['customer_name'] }} &middot; {{ $tokens['site_name'] }} &middot; {{ $tokens['date'] }}
    </p>

    <p style="white-space: pre-line; margin: 0 0 24px;">{{ \Illuminate\Support\Str::limit($ticket->message, 2000) }}</p>

    <p style="margin-top: 24px;">
        <a href="{{ $url }}">{{ \App\Support\EmailTemplates::text('ticket-opened', 'button', $tokens) }}</a>
    </p>
</body>
</html>
