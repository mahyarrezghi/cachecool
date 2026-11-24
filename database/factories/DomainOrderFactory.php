<?php

namespace Database\Factories;

use App\Models\DomainOrder;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DomainOrder>
 */
class DomainOrderFactory extends Factory
{
    protected $model = DomainOrder::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'site_id' => null,
            'invoice_id' => null,
            'domain' => fake()->unique()->domainName(),
            'status' => DomainOrder::STATUS_PENDING_PAYMENT,
            'cost_cents' => 1500,
            'price_cents' => 1950,
            'currency' => 'EUR',
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => DomainOrder::STATUS_PAID,
            'paid_at' => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => DomainOrder::STATUS_COMPLETED,
            'paid_at' => now(),
            'completed_at' => now(),
            'period_start' => now(),
            'period_end' => now()->addYear(),
        ]);
    }

    public function completedAt(CarbonInterface $completedAt): static
    {
        return $this->state(fn () => [
            'status' => DomainOrder::STATUS_COMPLETED,
            'paid_at' => $completedAt,
            'completed_at' => $completedAt,
            'period_start' => $completedAt,
            'period_end' => $completedAt->copy()->addYear(),
        ]);
    }
}
