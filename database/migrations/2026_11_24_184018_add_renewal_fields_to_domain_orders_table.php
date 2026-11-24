<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domain_orders', function (Blueprint $table) {
            $table->foreignId('renewal_of_id')->nullable()->after('invoice_id')->constrained('domain_orders')->nullOnDelete();
            $table->timestamp('period_start')->nullable()->after('currency');
            $table->timestamp('period_end')->nullable()->after('period_start');

            $table->index(['status', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('domain_orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'completed_at']);
            $table->dropConstrainedForeignId('renewal_of_id');
            $table->dropColumn(['period_start', 'period_end']);
        });
    }
};
