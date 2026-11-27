<?php

namespace App\Services\Support;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\Sites\UserStorage;
use Illuminate\Http\UploadedFile;

class TicketAttachments
{
    public function __construct(private UserStorage $storage) {}

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function store(Ticket $ticket, ?TicketReply $reply, array $files, User $user): void
    {
        $owner = $ticket->user ?? $user;

        $this->storage->storeTicketFiles($owner, $files, function () use ($ticket, $reply, $files, $user, $owner) {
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
