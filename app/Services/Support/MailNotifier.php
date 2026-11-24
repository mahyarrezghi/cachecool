<?php

namespace App\Services\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailNotifier
{
    public function toAdmins(object $mail, ?User $except = null): void
    {
        $admins = User::query()
            ->where('role', 'admin')
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->orderBy('id')
            ->get();

        foreach ($admins as $admin) {
            $this->to($admin->email, clone $mail);
        }
    }

    public function to(string $email, object $mail): void
    {
        try {
            Mail::to($email)->queue($mail->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not queue email notification', [
                'email' => $email,
                'mailable' => $mail::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
