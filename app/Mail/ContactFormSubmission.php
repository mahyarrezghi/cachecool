<?php

namespace App\Mail;

use App\Models\FormSubmission;
use App\Models\Site;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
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
            subject: EmailTemplates::subject('contact-form', [
                'site_name' => $this->site->name,
                'site_url' => $this->site->primaryUrl(),
                'date' => $this->submission->created_at->format('M j, Y H:i'),
                'page_path' => $this->submission->page_path,
            ]),
            replyTo: $this->replyAddress(),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.contact-form');
    }

    /**
     * @return list<Address>
     */
    private function replyAddress(): array
    {
        $email = (string) (data_get($this->submission->data, 'email') ?? '');

        return filter_var($email, FILTER_VALIDATE_EMAIL)
            ? [new Address($email, $this->submission->sender())]
            : [];
    }
}
