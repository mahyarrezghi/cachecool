<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketReplied extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public TicketReply $reply,
        public bool $forAdmin,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject(
                'ticket-replied',
                [
                    'ticket_number' => $this->ticket->numberLabel(),
                    'ticket_subject' => $this->ticket->subject,
                    'author' => $this->reply->authorName(),
                    'date' => $this->reply->created_at->format('M j, Y H:i'),
                ],
                $this->forAdmin ? 'subject_admin' : 'subject',
            ),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket-replied');
    }
}
