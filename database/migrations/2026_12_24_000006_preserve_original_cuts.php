<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->string('original_id')->nullable()->unique();
            $table->decimal('original_start', 14, 3)->nullable();
            $table->boolean('alternate')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropUnique(['original_id']);
            $table->dropColumn(['original_id', 'original_start', 'alternate']);
        });
    }
};
