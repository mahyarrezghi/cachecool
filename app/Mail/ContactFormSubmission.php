<?php

namespace App\Mail;

use App\Models\FormSubmission;
use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactFormSubmission extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Site $site,
        public FormSubmission $submission,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New message from '.$this->site->name.' website',
            replyTo: $this->replyAddress(),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.contact-form');
    }

    /**
     * @return list<array{email: string, name: string}>
     */
    private function replyAddress(): array
    {
        $email = (string) (data_get($this->submission->data, 'email') ?? '');

        return filter_var($email, FILTER_VALIDATE_EMAIL)
            ? [['email' => $email, 'name' => $this->submission->sender()]]
            : [];
    }
}
