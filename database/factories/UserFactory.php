<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withBillingDetails(): static
    {
        return $this->state(fn (array $attributes) => [
            'billing_name' => fake()->name(),
            'billing_company' => null,
            'billing_vat_id' => null,
            'billing_address_line1' => fake()->streetAddress(),
            'billing_address_line2' => null,
            'billing_city' => fake()->city(),
            'billing_postal_code' => fake()->postcode(),
            'billing_country' => 'DE',
        ]);
    }
}
