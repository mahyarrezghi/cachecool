<?php

namespace App\Mail;

use App\Models\Site;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyContactEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Site $site,
        public string $verificationUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('verify-contact-email', ['site_name' => $this->site->name]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.verify-contact-email');
    }
}
