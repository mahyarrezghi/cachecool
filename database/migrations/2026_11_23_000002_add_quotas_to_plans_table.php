<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('storage_mb')->nullable()->after('max_sites');
            $table->unsignedInteger('ticket_storage_mb')->nullable()->after('storage_mb');
            $table->unsignedInteger('max_open_tickets')->nullable()->after('ticket_storage_mb');
        });

        $quotas = [
            'free' => ['storage_mb' => 250, 'ticket_storage_mb' => 50, 'max_open_tickets' => 5],
            'pro' => ['storage_mb' => 5000, 'ticket_storage_mb' => 500, 'max_open_tickets' => 25],
            'agency' => ['storage_mb' => 25000, 'ticket_storage_mb' => 2000, 'max_open_tickets' => 100],
        ];

        foreach ($quotas as $slug => $values) {
            DB::table('plans')->where('slug', $slug)->update($values);
        }
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['storage_mb', 'ticket_storage_mb', 'max_open_tickets']);
        });
    }
};
