<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'slug' => Str::slug($name),
            'name' => Str::title($name),
            'description' => fake()->sentence(),
            'price_cents' => 1200,
            'yearly_price_cents' => 12000,
            'yearly_only' => false,
            'currency' => config('billing.currency', 'EUR'),
            'max_sites' => 5,
            'custom_domain' => true,
            'features' => ['5 websites', 'Custom domains'],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 10,
        ];
    }

    public function yearlyOnly(): self
    {
        return $this->state(fn (): array => ['yearly_only' => true]);
    }
}
