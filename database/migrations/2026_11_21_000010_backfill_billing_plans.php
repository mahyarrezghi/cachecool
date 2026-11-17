<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $plans = [
            [
                'slug' => 'free',
                'name' => 'Free',
                'description' => 'One website on a platform subdomain.',
                'price_cents' => 0,
                'currency' => 'USD',
                'max_sites' => 1,
                'custom_domain' => false,
                'features' => json_encode(['1 website', 'Platform subdomain', 'Contact form inbox']),
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 0,
            ],
            [
                'slug' => 'pro',
                'name' => 'Pro',
                'description' => 'For businesses that need their own domain.',
                'price_cents' => 1200,
                'currency' => 'USD',
                'max_sites' => 5,
                'custom_domain' => true,
                'features' => json_encode(['5 websites', 'Custom domains', 'Contact form inbox']),
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 10,
            ],
            [
                'slug' => 'agency',
                'name' => 'Agency',
                'description' => 'For freelancers and agencies managing several sites.',
                'price_cents' => 2900,
                'currency' => 'USD',
                'max_sites' => 25,
                'custom_domain' => true,
                'features' => json_encode(['25 websites', 'Custom domains', 'Contact form inbox']),
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 20,
            ],
        ];

        foreach ($plans as $plan) {
            DB::table('plans')->insert($plan + ['created_at' => $now, 'updated_at' => $now]);
        }

        $proId = DB::table('plans')->where('slug', 'pro')->value('id');

        DB::table('users')->orderBy('id')->each(function ($user) use ($proId, $now) {
            DB::table('subscriptions')->insert([
                'user_id' => $user->id,
                'plan_id' => $proId,
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        $ids = DB::table('plans')->whereIn('slug', ['free', 'pro', 'agency'])->pluck('id');

        DB::table('invoices')->whereIn('plan_id', $ids)->delete();
        DB::table('subscriptions')->whereIn('plan_id', $ids)->delete();
        DB::table('plans')->whereIn('id', $ids)->delete();
    }
};
