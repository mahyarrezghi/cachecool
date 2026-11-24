<?php

namespace App\Models;

use App\Mail\DomainOrderCancelled;
use App\Mail\DomainOrderCompleted;
use App\Services\Support\MailNotifier;
use App\Support\Format;
use Database\Factories\DomainOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'uuid', 'number', 'user_id', 'site_id', 'invoice_id', 'renewal_of_id', 'domain', 'status',
    'cost_cents', 'price_cents', 'currency', 'period_start', 'period_end', 'paid_at', 'completed_at', 'notes',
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
            'period_start' => 'datetime',
            'period_end' => 'datetime',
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

    public function renewalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewal_of_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(self::class, 'renewal_of_id');
    }

    public function isRenewal(): bool
    {
        return $this->renewal_of_id !== null;
    }

    public function hasOpenRenewal(): bool
    {
        return $this->renewals()
            ->where('status', '!=', self::STATUS_CANCELLED)
            ->exists();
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
        if ($this->isCompleted()) {
            return;
        }

        $completedAt = $this->completed_at ?? now();

        $this->forceFill([
            'status' => self::STATUS_COMPLETED,
            'completed_at' => $completedAt,
            'period_start' => $this->period_start ?? $completedAt,
            'period_end' => $this->period_end ?? $completedAt->copy()->addYear(),
        ])->save();

        $this->notifyOwner(new DomainOrderCompleted($this));
    }

    public function markCancelled(): void
    {
        if ($this->isCompleted() || $this->isCancelled()) {
            return;
        }

        $this->forceFill(['status' => self::STATUS_CANCELLED])->save();

        $this->notifyOwner(new DomainOrderCancelled($this));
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
        return Format::money($cents, $this->currency);
    }

    private function notifyOwner(object $mail): void
    {
        if ($this->user) {
            app(MailNotifier::class)->to($this->user->email, $mail);
        }
    }
}
