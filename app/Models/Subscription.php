<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'plan_id', 'status', 'interval', 'starts_at', 'ends_at',
    'cancel_at_period_end', 'canceled_at', 'reminded_at', 'provider', 'provider_ref',
])]
class Subscription extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'canceled_at' => 'datetime',
            'reminded_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function intervalLabel(): string
    {
        return $this->interval === 'year' ? 'Yearly' : 'Monthly';
    }

    public function endsWithinGrace(int $graceDays): bool
    {
        if (! $this->ends_at) {
            return true;
        }

        return now()->lessThanOrEqualTo($this->ends_at->copy()->addDays($graceDays));
    }
}
