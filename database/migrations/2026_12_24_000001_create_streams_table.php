<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('streams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('source')->unique();
            $table->string('status')->default('queued');
            $table->integer('duration')->nullable();
            $table->integer('length');
            $table->integer('limit');
            $table->integer('spacing');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('clips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $table->integer('start');
            $table->integer('duration');
            $table->string('signal');
            $table->timestamps();
            $table->unique(['stream_id', 'start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clips');
        Schema::dropIfExists('streams');
    }
};
