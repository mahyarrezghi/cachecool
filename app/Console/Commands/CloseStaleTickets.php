<?php

namespace App\Console\Commands;

use App\Mail\TicketAutoClosed;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Services\Support\MailNotifier;
use App\Support\Settings;
use Illuminate\Console\Command;

class CloseStaleTickets extends Command
{
    protected $signature = 'tickets:auto-close {--days= : Override the configured inactivity period}';

    protected $description = 'Close answered tickets whose last admin reply is older than the configured days';

    public function handle(MailNotifier $notifier): int
    {
        if (Settings::get('ticket_auto_close_enabled', '1') === '0') {
            $this->components->info('Ticket auto-close is disabled.');

            return self::SUCCESS;
        }

        $days = $this->option('days');
        $days = $days !== null && $days !== ''
            ? (int) $days
            : (int) (Settings::get('ticket_auto_close_days') ?: 5);
        $days = max(1, $days);

        $threshold = now()->subDays($days);

        $stale = Ticket::query()
            ->with('user')
            ->where('status', Ticket::STATUS_ANSWERED)
            ->whereHas('replies', fn ($query) => $query->where('author_type', TicketReply::AUTHOR_ADMIN))
            ->whereDoesntHave('replies', fn ($query) => $query
                ->where('author_type', TicketReply::AUTHOR_ADMIN)
                ->where('created_at', '>=', $threshold))
            ->get();

        foreach ($stale as $ticket) {
            $ticket->forceFill([
                'status' => Ticket::STATUS_CLOSED,
                'tenant_unread' => false,
                'admin_unread' => false,
            ])->save();

            if ($ticket->user) {
                $notifier->to($ticket->user->email, new TicketAutoClosed($ticket));
            }
        }

        $closed = $stale->count();

        $this->components->info("Closed {$closed} stale answered ticket(s) after {$days} day(s).");

        return self::SUCCESS;
    }
}
