<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->unsignedSmallInteger('trim_start')->default(0);
            $table->unsignedSmallInteger('trim_end')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn(['trim_start', 'trim_end']));
    }
};
