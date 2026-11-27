<?php

namespace App\Models;

use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['ticket_number', 'user_id', 'site_id', 'subject', 'message', 'status', 'tenant_unread', 'admin_unread'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    public const STATUS_WAITING = 'waiting';

    public const STATUS_ANSWERED = 'answered';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_CLOSED = 'closed';

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->ticket_number ??= static::generateNumber();
        });

        static::deleting(function (Ticket $ticket) {
            $bytes = (int) $ticket->attachments()->sum('size');

            if ($bytes > 0) {
                User::query()
                    ->whereKey($ticket->user_id)
                    ->where('ticket_bytes_used', '>=', $bytes)
                    ->decrement('ticket_bytes_used', $bytes);
            }

            Storage::disk('local')->deleteDirectory('tickets/'.$ticket->id);
        });
    }

    protected function casts(): array
    {
        return [
            'tenant_unread' => 'boolean',
            'admin_unread' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_WAITING => 'Waiting',
            self::STATUS_ANSWERED => 'Answered',
            self::STATUS_IN_PROGRESS => 'In progress',
            self::STATUS_CLOSED => 'Closed',
        ];
    }

    public function statusLabel(): string
    {
        return static::statuses()[$this->status] ?? $this->status;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function numberLabel(): string
    {
        return '#'.$this->ticket_number;
    }

    public static function generateNumber(): string
    {
        do {
            $number = (string) random_int(10000000, 99999999);
        } while (static::query()->where('ticket_number', $number)->exists());

        return $number;
    }

    public static function unreadForUser(int $userId): int
    {
        return static::query()
            ->where('user_id', $userId)
            ->where('tenant_unread', true)
            ->where('status', '!=', self::STATUS_CLOSED)
            ->count();
    }

    public static function unreadForAdmin(): int
    {
        return static::query()
            ->where('admin_unread', true)
            ->where('status', '!=', self::STATUS_CLOSED)
            ->count();
    }
}
