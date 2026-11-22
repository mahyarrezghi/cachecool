<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('plans')
            ->where('currency', '!=', (string) config('billing.currency', 'EUR'))
            ->update([
                'currency' => (string) config('billing.currency', 'EUR'),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('plans')->update(['currency' => 'USD', 'updated_at' => now()]);
    }
};
