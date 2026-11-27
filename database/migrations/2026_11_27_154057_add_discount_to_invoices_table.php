<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('discount_code_id')->nullable()->after('subscription_id')->constrained()->nullOnDelete();
            $table->string('discount_code', 50)->nullable()->after('discount_code_id');
            $table->unsignedInteger('discount_cents')->default(0)->after('subtotal_cents');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_code_id');
            $table->dropColumn(['discount_code', 'discount_cents']);
        });
    }
};
