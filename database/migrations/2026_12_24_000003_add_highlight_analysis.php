<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('openai_key')->nullable();
            $table->boolean('ai_enabled')->default(false);
            $table->string('ai_model')->default('gpt-4o-mini');
            $table->string('ai_language')->default('English');
            $table->string('ai_profile')->default('auto');
            $table->integer('ai_limit')->default(12);
            $table->string('verified_channel')->nullable();
        });
        Schema::table('streams', function (Blueprint $table) {
            $table->integer('ai_requests')->default(0);
            $table->json('analysis')->nullable();
            $table->boolean('ai_failed')->default(false);
        });
        Schema::table('clips', function (Blueprint $table) {
            $table->integer('score')->nullable();
            $table->string('reason')->nullable();
            $table->string('profile')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['openai_key', 'ai_enabled', 'ai_model', 'ai_language', 'ai_profile', 'ai_limit', 'verified_channel']));
        Schema::table('streams', fn (Blueprint $table) => $table->dropColumn(['ai_requests', 'analysis', 'ai_failed']));
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn(['score', 'reason', 'profile']));
    }
};
