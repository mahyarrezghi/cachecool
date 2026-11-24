<?php

namespace App\Mail;

use App\Models\Subscription;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Subscription $subscription) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('subscription-reminder', [
                'plan' => $this->subscription->plan->name,
                'date' => $this->subscription->ends_at?->format('M j, Y') ?? '—',
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.subscription-reminder');
    }
}
