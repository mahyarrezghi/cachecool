<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <h2 style="margin: 0 0 8px;">Your ticket was closed</h2>
    <p style="margin: 0 0 16px; color: #6b7280;">
        {{ $ticket->numberLabel() }} &middot; {{ $ticket->subject }}
    </p>

    <p style="margin: 0 0 24px;">
        This ticket was closed automatically after a period of inactivity. If you still need help,
        open a new ticket and we will pick it up.
    </p>

    <p style="margin-top: 24px;">
        <a href="{{ route('support.show', $ticket) }}">View the ticket</a>
    </p>
</body>
</html>
