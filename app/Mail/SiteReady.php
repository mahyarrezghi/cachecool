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

class SiteReady extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Site $site) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('site-ready', [
                'site_name' => $this->site->name,
                'site_url' => $this->site->primaryUrl(),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.site-ready');
    }
}
