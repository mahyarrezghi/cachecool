<?php

namespace App\Notifications;

use App\Support\EmailTemplates;
use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage|Mailable
    {
        $verificationUrl = $this->verificationUrl($notifiable);

        if (static::$toMailCallback) {
            return call_user_func(static::$toMailCallback, $notifiable, $verificationUrl);
        }

        return (new MailMessage)
            ->subject(EmailTemplates::subject('verify-account', ['user_name' => $notifiable->name ?? 'there']))
            ->view('mail.verify-account', [
                'user' => $notifiable,
                'url' => $verificationUrl,
            ]);
    }
}
