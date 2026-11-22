<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->change();
            $table->foreign('plan_id')->references('id')->on('plans')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable(false)->change();
            $table->foreign('plan_id')->references('id')->on('plans')->restrictOnDelete();
        });
    }
};
