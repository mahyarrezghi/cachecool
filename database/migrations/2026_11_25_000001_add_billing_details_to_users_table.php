<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('billing_name')->nullable()->after('email_verified_at');
            $table->string('billing_company')->nullable()->after('billing_name');
            $table->string('billing_vat_id', 60)->nullable()->after('billing_company');
            $table->string('billing_address_line1')->nullable()->after('billing_vat_id');
            $table->string('billing_address_line2')->nullable()->after('billing_address_line1');
            $table->string('billing_city')->nullable()->after('billing_address_line2');
            $table->string('billing_postal_code', 32)->nullable()->after('billing_city');
            $table->char('billing_country', 2)->nullable()->index()->after('billing_postal_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['billing_country']);
            $table->dropColumn([
                'billing_name',
                'billing_company',
                'billing_vat_id',
                'billing_address_line1',
                'billing_address_line2',
                'billing_city',
                'billing_postal_code',
                'billing_country',
            ]);
        });
    }
};
