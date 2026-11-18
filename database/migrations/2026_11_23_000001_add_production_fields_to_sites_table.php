<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('domain_status', 24)->default('none')->after('domain_verified_at')->index();
            $table->string('domain_verification_mode', 16)->nullable()->after('domain_status');
            $table->text('domain_error')->nullable()->after('domain_verification_mode');
            $table->timestamp('domain_checked_at')->nullable()->after('domain_error');
            $table->timestamp('domain_provisioned_at')->nullable()->after('domain_checked_at');
            $table->timestamp('tls_provisioned_at')->nullable()->after('domain_provisioned_at');
            $table->string('cpanel_alias', 255)->nullable()->after('tls_provisioned_at');
            $table->timestamp('contact_email_verified_at')->nullable()->after('contact_email');
        });

        DB::table('sites')->whereNotNull('domain_verified_at')->update([
            'domain_status' => 'active',
            'domain_provisioned_at' => DB::raw('domain_verified_at'),
            'tls_provisioned_at' => DB::raw('domain_verified_at'),
        ]);

        DB::table('sites')
            ->whereNotNull('custom_domain')
            ->whereNull('domain_verified_at')
            ->update(['domain_status' => 'pending_dns']);
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropIndex(['domain_status']);
            $table->dropColumn([
                'domain_status',
                'domain_verification_mode',
                'domain_error',
                'domain_checked_at',
                'domain_provisioned_at',
                'tls_provisioned_at',
                'cpanel_alias',
                'contact_email_verified_at',
            ]);
        });
    }
};
