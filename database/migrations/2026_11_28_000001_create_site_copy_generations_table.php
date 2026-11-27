<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_copy_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('queued');
            $table->json('options')->nullable();
            $table->json('brief')->nullable();
            $table->json('generated')->nullable();
            $table->json('previous')->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('prompt_version')->default(1);
            $table->unsignedInteger('current_page')->default(0);
            $table->unsignedInteger('total_pages')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->index(['site_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_copy_generations');
    }
};
