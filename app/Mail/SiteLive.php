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

class SiteLive extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Site $site) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('site-live', [
                'site_name' => $this->site->name,
                'domain' => $this->site->custom_domain,
                'site_url' => 'https://'.$this->site->custom_domain,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.site-live');
    }
}
