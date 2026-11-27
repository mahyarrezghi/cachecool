<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_claims', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->foreignId('site_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
            $table->index('site_id');
        });

        $this->backfill();
    }

    /**
     * Existing custom domains are already live, so they become verified
     * claims. Pending ones keep a normal expiry so an abandoned name frees
     * up. Open domain orders reserve their name for the buyer.
     */
    private function backfill(): void
    {
        $now = now();

        DB::table('sites')
            ->whereNotNull('custom_domain')
            ->orderBy('id')
            ->each(function (object $site) use ($now) {
                DB::table('domain_claims')->insertOrIgnore([
                    'domain' => $site->custom_domain,
                    'site_id' => $site->id,
                    'user_id' => $site->user_id,
                    'status' => $site->domain_verified_at ? 'verified' : 'pending',
                    'expires_at' => $site->domain_verified_at ? null : $now->copy()->addDays(7),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });

        DB::table('domain_orders')
            ->whereIn('status', ['pending_payment', 'paid'])
            ->whereNotNull('site_id')
            ->orderBy('id')
            ->each(function (object $order) use ($now) {
                DB::table('domain_claims')->insertOrIgnore([
                    'domain' => $order->domain,
                    'site_id' => $order->site_id,
                    'user_id' => $order->user_id,
                    'status' => 'purchased',
                    'expires_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_claims');
    }
};
