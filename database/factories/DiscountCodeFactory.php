<?php

namespace Database\Factories;

use App\Models\DiscountCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DiscountCode>
 */
class DiscountCodeFactory extends Factory
{
    protected $model = DiscountCode::class;

    public function definition(): array
    {
        return [
            'code' => Str::upper(fake()->unique()->bothify('SAVE####')),
            'description' => fake()->sentence(),
            'type' => DiscountCode::TYPE_PERCENT,
            'value' => 20,
            'currency' => config('billing.currency', 'EUR'),
            'max_redemptions' => null,
            'once_per_user' => true,
            'starts_at' => null,
            'expires_at' => null,
            'is_active' => true,
        ];
    }
}
