<?php

namespace Database\Factories;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'site_id' => null,
            'subject' => fake()->sentence(4),
            'message' => fake()->paragraph(),
            'status' => Ticket::STATUS_WAITING,
            'tenant_unread' => false,
            'admin_unread' => true,
        ];
    }
}
