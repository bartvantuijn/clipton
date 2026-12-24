<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->string('decision')->default('pending')->index();
            $table->string('title', 100)->nullable();
        });
        Schema::table('streams', function (Blueprint $table) {
            $table->string('twitch_id')->nullable()->unique();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('channel')->nullable();
            $table->json('seen_vods')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->boolean('check_failed')->default(false);
            $table->integer('clip_length')->default(20);
            $table->integer('clip_limit')->default(10);
            $table->integer('clip_spacing')->default(90);
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn(['decision', 'title']));
        Schema::table('streams', function (Blueprint $table) {
            $table->dropUnique(['twitch_id']);
            $table->dropColumn('twitch_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['channel', 'seen_vods', 'checked_at', 'check_failed', 'clip_length', 'clip_limit', 'clip_spacing']));
    }
};
