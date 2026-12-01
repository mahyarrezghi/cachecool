<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'slug', 'name', 'description', 'price_cents', 'yearly_price_cents', 'yearly_only', 'currency', 'max_sites',
    'storage_mb', 'ticket_storage_mb', 'max_open_tickets', 'custom_domain', 'features',
    'is_active', 'is_default', 'sort_order',
])]
class Plan extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'price_cents' => 'integer',
            'yearly_price_cents' => 'integer',
            'yearly_only' => 'boolean',
            'max_sites' => 'integer',
            'storage_mb' => 'integer',
            'ticket_storage_mb' => 'integer',
            'max_open_tickets' => 'integer',
            'custom_domain' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public static function defaultPlan(): ?self
    {
        return static::query()->where('is_default', true)->first();
    }

    public function isFree(): bool
    {
        return $this->price_cents === 0;
    }

    public function formattedPrice(): string
    {
        if ($this->isFree()) {
            return 'Free';
        }

        return Format::money($this->price_cents, $this->currency).'/mo';
    }

    public function hasYearlyPrice(): bool
    {
        return $this->yearly_price_cents !== null;
    }

    public function isYearlyOnly(): bool
    {
        return $this->yearly_only && ! $this->isFree() && $this->hasYearlyPrice();
    }

    public function allowsMonthly(): bool
    {
        return ! $this->isYearlyOnly();
    }

    public function defaultInterval(): string
    {
        return $this->isYearlyOnly() ? 'year' : 'month';
    }

    public function formattedPriceFor(?string $interval): string
    {
        if ($interval === 'year' && $this->hasYearlyPrice()) {
            return $this->formattedYearlyPrice() ?? $this->formattedPrice();
        }

        return $this->formattedPrice();
    }

    public function formattedYearlyPrice(): ?string
    {
        if (! $this->hasYearlyPrice()) {
            return null;
        }

        return Format::money($this->yearly_price_cents, $this->currency).'/yr';
    }

    /**
     * Percentage saved by paying yearly instead of twelve monthly payments.
     * Null when yearly billing is not an alternative to a monthly price.
     */
    public function yearlySavingPercent(): ?int
    {
        $yearly = $this->yearly_price_cents;

        if ($yearly === null || $this->price_cents <= 0 || $this->isYearlyOnly()) {
            return null;
        }

        $percent = (int) round(100 - ($yearly / ($this->price_cents * 12) * 100));

        return $percent > 0 ? $percent : null;
    }

    public function priceFor(string $interval): int
    {
        return $interval === 'year' && $this->hasYearlyPrice()
            ? $this->yearly_price_cents
            : $this->price_cents;
    }

    public function siteLimitLabel(): string
    {
        return $this->max_sites === null
            ? 'Unlimited websites'
            : $this->max_sites.' '.($this->max_sites === 1 ? 'website' : 'websites');
    }
}
