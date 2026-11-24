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

class AdminNewSite extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Site $site) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('admin-new-site', [
                'site_name' => $this->site->name,
                'site_slug' => $this->site->slug,
                'owner_name' => $this->site->user?->name ?? 'Unknown',
                'owner_email' => $this->site->user?->email ?? '—',
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.admin-new-site');
    }
}
