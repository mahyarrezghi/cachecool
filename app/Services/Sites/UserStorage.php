<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class UserStorage
{
    public function __construct(
        private SiteAssets $assets,
        private PlanAccess $access,
    ) {}

    public function siteBytes(User $user): int
    {
        return (int) $user->sites()->sum('bytes_used');
    }

    public function ticketBytes(User $user): int
    {
        return (int) $user->newQuery()
            ->whereKey($user->getKey())
            ->value('ticket_bytes_used');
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

    /**
     * Quota-check and store one website file under the shared user lock.
     */
    public function storeSiteFile(User $owner, Site $site, UploadedFile $file, string $prefix = 'img', string $errorKey = 'file'): string
    {
        return Cache::lock('user-storage:'.$owner->id, 10)->block(5, function () use ($owner, $site, $file, $prefix, $errorKey) {
            if (! $this->canStoreSiteFile($owner, (int) $file->getSize())) {
                throw ValidationException::withMessages([
                    $errorKey => 'This account has reached its website storage limit. Delete unused images to upload more.',
                ]);
            }

            return $this->assets->store($site, $file, $prefix, $errorKey);
        });
    }

    /**
     * Quota-check and run a ticket attachment write under the shared user lock.
     *
     * @param  array<int, UploadedFile>  $files
     * @param  Closure(): void  $store
     */
    public function storeTicketFiles(User $owner, array $files, Closure $store): void
    {
        if ($files === []) {
            return;
        }

        Cache::lock('user-storage:'.$owner->id, 10)->block(5, function () use ($owner, $files, $store) {
            if (! $this->canStoreTicketFiles($owner, $files)) {
                throw ValidationException::withMessages([
                    'attachments' => 'This account has reached its ticket attachment storage limit.',
                ]);
            }

            $store();
        });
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
