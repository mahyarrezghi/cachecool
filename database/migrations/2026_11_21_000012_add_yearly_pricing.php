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
            $table->unsignedInteger('yearly_price_cents')->nullable()->after('price_cents');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('interval', 10)->default('month')->after('status');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('interval', 10)->nullable()->after('currency');
        });

        DB::table('plans')->where('slug', 'pro')->whereNull('yearly_price_cents')->update(['yearly_price_cents' => 12000]);
        DB::table('plans')->where('slug', 'agency')->whereNull('yearly_price_cents')->update(['yearly_price_cents' => 29000]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('interval');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('interval');
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('yearly_price_cents');
        });
    }
};
