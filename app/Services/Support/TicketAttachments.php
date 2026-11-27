<?php

namespace App\Services\Support;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\Sites\UserStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class TicketAttachments
{
    public function __construct(private UserStorage $storage) {}

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function store(Ticket $ticket, ?TicketReply $reply, array $files, User $user): void
    {
        if ($files === []) {
            return;
        }

        $owner = $ticket->user ?? $user;

        Cache::lock('user-storage:'.$owner->id, 10)->block(5, function () use ($ticket, $reply, $files, $user, $owner) {
            if (! $this->storage->canStoreTicketFiles($owner, $files)) {
                throw ValidationException::withMessages([
                    'attachments' => 'This account has reached its ticket attachment storage limit.',
                ]);
            }

            foreach ($files as $file) {
                $path = $file->store('tickets/'.$ticket->id, 'local');

                if (! is_string($path)) {
                    continue;
                }

                $ticket->attachments()->create([
                    'reply_id' => $reply?->id,
                    'user_id' => $user->id,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'path' => $path,
                    'mime_type' => mb_substr((string) $file->getMimeType(), 0, 100),
                    'size' => $file->getSize(),
                ]);

                $owner->increment('ticket_bytes_used', (int) $file->getSize());
            }
        });
    }
}
