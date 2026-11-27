<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'uuid', 'number', 'user_id', 'plan_id', 'subscription_id', 'discount_code_id',
    'discount_code', 'amount_cents', 'subtotal_cents', 'discount_cents', 'tax_cents',
    'tax_percent', 'currency', 'interval', 'status', 'period_start', 'period_end',
    'paid_at', 'method', 'reference', 'notes', 'meta', 'billing_name', 'billing_company',
    'billing_vat_id', 'billing_address_line1', 'billing_address_line2', 'billing_city',
    'billing_postal_code', 'billing_country',
])]
class Invoice extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'paid_at' => 'datetime',
            'amount_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_cents' => 'integer',
            'tax_percent' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            $invoice->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function domainOrder(): HasOne
    {
        return $this->hasOne(DomainOrder::class);
    }

    public function isDomainOrder(): bool
    {
        return ($this->meta['type'] ?? null) === 'domain';
    }

    public function isDomainRenewal(): bool
    {
        return $this->isDomainOrder() && (bool) ($this->meta['renewal'] ?? false);
    }

    public function isPlanRenewal(): bool
    {
        return ($this->meta['type'] ?? null) === 'plan_renewal';
    }

    public function domainName(): ?string
    {
        return $this->meta['domain'] ?? null;
    }

    public function description(): string
    {
        if ($this->isDomainOrder()) {
            $label = $this->isDomainRenewal() ? 'Domain renewal' : 'Domain registration';

            return $label.' — '.($this->domainName() ?? 'domain');
        }

        return $this->plan?->name ? $this->plan->name.' plan' : 'Plan';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function formattedAmount(): string
    {
        return $this->formatMoney($this->amount_cents);
    }

    public function formattedSubtotal(): string
    {
        return $this->formatMoney($this->subtotal_cents ?? $this->amount_cents);
    }

    public function formattedDiscount(): string
    {
        return $this->formatMoney((int) $this->discount_cents);
    }

    public function hasDiscount(): bool
    {
        return (int) $this->discount_cents > 0;
    }

    public function formattedTax(): string
    {
        return $this->formatMoney($this->tax_cents);
    }

    private function formatMoney(int $cents): string
    {
        return Format::money($cents, $this->currency);
    }

    public function taxRateLabel(): string
    {
        return rtrim(rtrim(number_format((float) ($this->tax_percent ?? 0), 2), '0'), '.').'%';
    }

    public function intervalLabel(): string
    {
        return match ($this->interval) {
            'year' => 'Yearly',
            'one_time' => 'One-time',
            default => 'Monthly',
        };
    }
}
