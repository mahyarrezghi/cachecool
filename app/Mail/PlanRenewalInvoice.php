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

class PlanRenewalInvoice extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('plan-renewal-invoice', [
                'plan' => $this->invoice->plan?->name ?? '—',
                'invoice_number' => $this->invoice->number,
                'amount' => $this->invoice->formattedAmount(),
                'date' => $this->invoice->period_start?->format('M j, Y') ?? '—',
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.plan-renewal-invoice');
    }
}
