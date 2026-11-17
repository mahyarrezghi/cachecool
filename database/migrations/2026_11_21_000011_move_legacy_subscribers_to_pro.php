<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = DB::table('plans')->where('slug', 'legacy')->first();

        if (! $legacy) {
            return;
        }

        $now = now();

        $proId = DB::table('plans')->where('slug', 'pro')->value('id');

        if (! $proId) {
            $proId = DB::table('plans')->insertGetId([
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
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('subscriptions')
            ->where('plan_id', $legacy->id)
            ->update(['plan_id' => $proId, 'updated_at' => $now]);

        DB::table('invoices')
            ->where('plan_id', $legacy->id)
            ->update(['plan_id' => $proId, 'updated_at' => $now]);

        DB::table('plans')->where('id', $legacy->id)->delete();
    }

    public function down(): void
    {
        if (DB::table('plans')->where('slug', 'legacy')->exists()) {
            return;
        }

        $now = now();

        DB::table('plans')->insert([
            'slug' => 'legacy',
            'name' => 'Legacy',
            'description' => 'Grandfathered access for accounts created before billing.',
            'price_cents' => 0,
            'currency' => 'USD',
            'max_sites' => null,
            'custom_domain' => true,
            'features' => json_encode(['Unlimited websites', 'Custom domains']),
            'is_active' => false,
            'is_default' => false,
            'sort_order' => 90,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
