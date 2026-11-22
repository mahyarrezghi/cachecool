<?php

namespace App\Models;

use Database\Factories\DomainOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'uuid', 'number', 'user_id', 'site_id', 'invoice_id', 'domain', 'status',
    'cost_cents', 'price_cents', 'currency', 'paid_at', 'completed_at', 'notes',
])]
class DomainOrder extends Model
{
    /** @use HasFactory<DomainOrderFactory> */
    use HasFactory;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected static function booted(): void
    {
        static::creating(function (DomainOrder $order) {
            $order->uuid ??= (string) Str::uuid();
        });

        static::created(function (DomainOrder $order) {
            if (! $order->number) {
                $order->forceFill([
                    'number' => 'DOM-'.now()->format('Y').'-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
                ])->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'cost_cents' => 'integer',
            'price_cents' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING_PAYMENT => 'Awaiting payment',
            self::STATUS_PAID => 'Paid — awaiting registration',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public function statusLabel(): string
    {
        return static::statuses()[$this->status] ?? $this->status;
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function markPaid(): void
    {
        if ($this->isAwaitingPayment()) {
            $this->forceFill([
                'status' => self::STATUS_PAID,
                'paid_at' => now(),
            ])->save();
        }
    }

    public function markCompleted(): void
    {
        $this->forceFill([
            'status' => self::STATUS_COMPLETED,
            'completed_at' => now(),
        ])->save();
    }

    public function markCancelled(): void
    {
        if (! $this->isCompleted()) {
            $this->forceFill(['status' => self::STATUS_CANCELLED])->save();
        }
    }

    public function formattedPrice(): string
    {
        return $this->formatMoney($this->price_cents);
    }

    public function formattedCost(): string
    {
        return $this->formatMoney($this->cost_cents);
    }

    private function formatMoney(int $cents): string
    {
        $prefix = match ($this->currency) {
            'EUR' => '€',
            'USD' => '$',
            default => $this->currency.' ',
        };

        return $prefix.number_format($cents / 100, 2);
    }
}
