<?php

namespace App\Models;

use Database\Factories\DomainClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['domain', 'site_id', 'user_id', 'status', 'expires_at'])]
class DomainClaim extends Model
{
    /** @use HasFactory<DomainClaimFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_PURCHASED = 'purchased';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A pending claim frees the name once its window passes; verified and
     * purchased claims hold it until they are released explicitly.
     */
    public function isExpired(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    public function isLive(): bool
    {
        return $this->status !== self::STATUS_PENDING || ! $this->isExpired();
    }

    /**
     * Never downgrade a live claim. A pending claim can become purchased,
     * and either can become verified.
     */
    public function mergeStatus(string $status): string
    {
        $rank = [
            self::STATUS_PENDING => 0,
            self::STATUS_PURCHASED => 1,
            self::STATUS_VERIFIED => 2,
        ];

        return ($rank[$this->status] ?? 0) >= ($rank[$status] ?? 0)
            ? $this->status
            : $status;
    }
}
