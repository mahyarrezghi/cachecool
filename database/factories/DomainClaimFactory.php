<?php

namespace Database\Factories;

use App\Models\DomainClaim;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DomainClaim>
 */
class DomainClaimFactory extends Factory
{
    protected $model = DomainClaim::class;

    public function definition(): array
    {
        return [
            'domain' => fake()->unique()->domainName(),
            'site_id' => Site::factory(),
            'user_id' => null,
            'status' => DomainClaim::STATUS_PENDING,
            'expires_at' => now()->addDays(7),
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'status' => DomainClaim::STATUS_VERIFIED,
            'expires_at' => null,
        ]);
    }

    public function purchased(): static
    {
        return $this->state(fn () => [
            'status' => DomainClaim::STATUS_PURCHASED,
            'expires_at' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => DomainClaim::STATUS_PENDING,
            'expires_at' => now()->subHour(),
        ]);
    }
}
