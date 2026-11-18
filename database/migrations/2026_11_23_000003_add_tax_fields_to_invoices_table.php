<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('subtotal_cents')->nullable()->after('amount_cents');
            $table->unsignedInteger('tax_cents')->default(0)->after('subtotal_cents');
            $table->decimal('tax_percent', 5, 2)->nullable()->after('tax_cents');
        });

        DB::table('invoices')->update([
            'subtotal_cents' => DB::raw('amount_cents'),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['subtotal_cents', 'tax_cents', 'tax_percent']);
        });
    }
};
