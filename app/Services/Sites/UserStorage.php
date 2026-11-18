<?php

namespace App\Services\Sites;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use Illuminate\Http\UploadedFile;

class UserStorage
{
    public function __construct(
        private SiteAssets $assets,
        private PlanAccess $access,
    ) {}

    public function siteBytes(User $user): int
    {
        return $user->sites()->get()->sum(fn ($site) => $this->assets->bytesFor($site));
    }

    public function ticketBytes(User $user): int
    {
        return (int) TicketAttachment::query()
            ->whereHas('ticket', fn ($query) => $query->where('user_id', $user->id))
            ->sum('size');
    }

    public function siteQuotaBytes(User $user): ?int
    {
        $megabytes = $this->access->storageQuotaMb($user);

        return $megabytes === null ? null : $megabytes * 1024 * 1024;
    }

    public function ticketQuotaBytes(User $user): ?int
    {
        $megabytes = $this->access->ticketStorageQuotaMb($user);

        return $megabytes === null ? null : $megabytes * 1024 * 1024;
    }

    public function canStoreSiteFile(User $user, int $bytes): bool
    {
        $quota = $this->siteQuotaBytes($user);

        return $quota === null || $this->siteBytes($user) + $bytes <= $quota;
    }

    public function canStoreTicketFile(User $user, int $bytes): bool
    {
        $quota = $this->ticketQuotaBytes($user);

        return $quota === null || $this->ticketBytes($user) + $bytes <= $quota;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function canStoreTicketFiles(User $user, array $files): bool
    {
        $bytes = array_sum(array_map(fn ($file) => (int) $file->getSize(), $files));

        return $this->canStoreTicketFile($user, $bytes);
    }

    public function openTickets(User $user): int
    {
        return Ticket::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', Ticket::STATUS_CLOSED)
            ->count();
    }

    public function canOpenTicket(User $user): bool
    {
        $max = $this->access->maxOpenTickets($user);

        return $max === null || $this->openTickets($user) < $max;
    }

    /**
     * @return array{used: int, max: ?int}
     */
    public function siteUsage(User $user): array
    {
        return ['used' => $this->siteBytes($user), 'max' => $this->siteQuotaBytes($user)];
    }

    /**
     * @return array{used: int, max: ?int}
     */
    public function ticketUsage(User $user): array
    {
        return ['used' => $this->ticketBytes($user), 'max' => $this->ticketQuotaBytes($user)];
    }
}
