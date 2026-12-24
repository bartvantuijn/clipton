<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('retention')->nullable();
            $table->json('archives')->nullable();
        });
        Schema::table('clips', fn (Blueprint $table) => $table->timestamp('removed_at')->nullable());
        Schema::table('publications', fn (Blueprint $table) => $table->json('legacy_sources')->nullable());
        DB::table('streams')->whereNotNull('expires_at')->update(['expires_at' => null]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['retention', 'archives']));
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn('removed_at'));
        Schema::table('publications', fn (Blueprint $table) => $table->dropColumn('legacy_sources'));
    }
};
