<?php

namespace App\Services\Support;

use App\Mail\TicketOpened;
use App\Mail\TicketReplied;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TicketNotifier
{
    public function opened(Ticket $ticket, ?User $actor = null): void
    {
        $url = route('admin.tickets.show', $ticket);

        foreach ($this->admins($actor) as $admin) {
            $this->send($admin->email, new TicketOpened($ticket, $url));
        }
    }

    public function replied(Ticket $ticket, TicketReply $reply, User $actor): void
    {
        if ($reply->author_type === TicketReply::AUTHOR_ADMIN) {
            $owner = $ticket->user;

            if ($owner && $owner->id !== $actor->id) {
                $this->send($owner->email, new TicketReplied(
                    $ticket,
                    $reply,
                    false,
                    route('support.show', $ticket),
                ));
            }

            return;
        }

        $url = route('admin.tickets.show', $ticket);

        foreach ($this->admins($actor) as $admin) {
            $this->send($admin->email, new TicketReplied($ticket, $reply, true, $url));
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function admins(?User $actor)
    {
        return User::query()
            ->where('role', 'admin')
            ->when($actor, fn ($query) => $query->whereKeyNot($actor->id))
            ->orderBy('id')
            ->get();
    }

    private function send(string $email, object $mail): void
    {
        try {
            Mail::to($email)->queue($mail->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not queue a ticket notification', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
