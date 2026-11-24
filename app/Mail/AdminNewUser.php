<?php

namespace App\Mail;

use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminNewUser extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: EmailTemplates::subject('admin-new-user', [
                'user_name' => $this->user->name,
                'user_email' => $this->user->email,
                'role' => ucfirst($this->user->role),
                'registered' => $this->user->created_at->format('M j, Y H:i'),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.admin-new-user');
    }
}
