<?php

namespace App\Mail;

use App\Models\DomainOrder;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DomainOrderCancelled extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public DomainOrder $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('domain-order-cancelled', [
                'domain' => $this->order->domain,
                'order_number' => $this->order->number,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.domain-order-cancelled');
    }
}
