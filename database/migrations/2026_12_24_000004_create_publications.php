<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('youtube')->nullable();
            $table->json('channel_stats')->nullable();
            $table->boolean('auto_publish')->default(false);
            $table->string('upload_times')->default('12:00,18:00');
            $table->string('visibility')->default('private');
            $table->text('description')->nullable();
            $table->boolean('made_for_kids')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->boolean('sync_failed')->default(false);
        });
        Schema::table('streams', fn (Blueprint $table) => $table->string('fingerprint')->nullable());
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clip_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('moment')->unique();
            $table->string('channel');
            $table->string('slot')->nullable()->unique();
            $table->timestamp('deadline')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('visibility');
            $table->boolean('made_for_kids');
            $table->string('state')->default('queued');
            $table->text('upload_url')->nullable();
            $table->string('youtube_id')->nullable()->unique();
            $table->json('statistics')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
        Schema::table('streams', fn (Blueprint $table) => $table->dropColumn('fingerprint'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['youtube', 'channel_stats', 'auto_publish', 'upload_times', 'visibility', 'description', 'made_for_kids', 'synced_at', 'sync_failed']));
    }
};
