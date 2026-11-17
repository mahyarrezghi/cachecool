<?php

namespace Tests\Concerns;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

trait GrantsPaidPlan
{
    protected function ensurePaidPlan(User $user, array $attributes = []): Plan
    {
        if ($subscription = $user->subscription()->with('plan')->first()) {
            return $subscription->plan;
        }

        $plan = Plan::factory()->create(array_merge([
            'price_cents' => 1200,
            'max_sites' => 5,
            'custom_domain' => true,
            'is_active' => true,
            'is_default' => false,
        ], $attributes));

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        return $plan;
    }
}
