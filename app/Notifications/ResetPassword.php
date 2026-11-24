<?php

namespace App\Notifications;

use App\Support\EmailTemplates;
use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPassword extends BaseResetPassword implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage|Mailable
    {
        if (static::$toMailCallback) {
            return call_user_func(static::$toMailCallback, $notifiable, $this->token);
        }

        return (new MailMessage)
            ->subject(EmailTemplates::subject('reset-password', [
                'user_name' => $notifiable->name ?? 'there',
                'expires' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
            ]))
            ->view('mail.reset-password', [
                'user' => $notifiable,
                'url' => $this->resetUrl($notifiable),
                'expires' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
            ]);
    }
}
