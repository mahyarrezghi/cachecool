<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketOpened extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('ticket-opened', [
                'ticket_number' => $this->ticket->numberLabel(),
                'ticket_subject' => $this->ticket->subject,
                'customer_name' => $this->ticket->user?->name ?? 'A customer',
                'site_name' => $this->ticket->site?->name ?? 'Account / billing',
                'date' => $this->ticket->created_at->format('M j, Y H:i'),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket-opened');
    }
}
