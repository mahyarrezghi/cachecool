<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'code', 'description', 'type', 'value', 'currency', 'max_redemptions',
    'once_per_user', 'starts_at', 'expires_at', 'is_active',
])]
class DiscountCode extends Model
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_redemptions' => 'integer',
            'once_per_user' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountRedemption::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isPercent(): bool
    {
        return $this->type === self::TYPE_PERCENT;
    }

    public function isFixed(): bool
    {
        return $this->type === self::TYPE_FIXED;
    }

    public function remainingUses(): ?int
    {
        if ($this->max_redemptions === null) {
            return null;
        }

        $used = $this->redemptions_count ?? $this->redemptions()->count();

        return max(0, $this->max_redemptions - $used);
    }

    public function discountFor(int $subtotalCents): int
    {
        $subtotalCents = max(0, $subtotalCents);

        $discount = $this->isPercent()
            ? (int) round($subtotalCents * min(100, max(0, $this->value)) / 100)
            : (int) $this->value;

        return min($discount, $subtotalCents);
    }

    public function label(): string
    {
        if ($this->isPercent()) {
            $percent = rtrim(rtrim(number_format($this->value, 2), '0'), '.');

            return $percent.'% off';
        }

        return Format::money($this->value, $this->currency).' off';
    }
}
