<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewInvoiceRequested extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('invoice-requested', [
                'user_name' => $this->invoice->user->name,
                'user_email' => $this->invoice->user->email,
                'invoice_number' => $this->invoice->number,
                'invoice_description' => $this->invoice->description(),
                'amount' => $this->invoice->formattedAmount(),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invoice-requested');
    }
}
