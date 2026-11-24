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

class TicketAutoClosed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Ticket $ticket) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('ticket-auto-closed', [
                'ticket_number' => $this->ticket->numberLabel(),
                'ticket_subject' => $this->ticket->subject,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket-auto-closed');
    }
}
