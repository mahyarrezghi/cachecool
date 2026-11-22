<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan_id' => Plan::factory(),
            'amount_cents' => 1200,
            'currency' => config('billing.currency', 'EUR'),
            'interval' => 'month',
            'status' => 'pending',
            'period_start' => now(),
            'period_end' => now()->addMonth(),
        ];
    }
}
