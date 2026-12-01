<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            $table->boolean('is_spam')->default(false)->after('read_at');
            $table->decimal('spam_score', 4, 3)->nullable()->after('is_spam');
            $table->timestamp('spam_checked_at')->nullable()->after('spam_score');
            $table->index(['site_id', 'is_spam']);
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            $table->dropIndex(['site_id', 'is_spam']);
            $table->dropColumn(['is_spam', 'spam_score', 'spam_checked_at']);
        });
    }
};
