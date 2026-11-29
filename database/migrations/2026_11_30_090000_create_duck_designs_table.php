<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A viewer's own duck designs (Duck Designer). One row per saved design, and
 * rows are immutable: editing a design saves a new row, so a pond can cache a
 * design forever by `public_id` and a duck mid-round never changes looks.
 *
 * `design` is colours and switches only (DuckDesignRules), never pixels.
 * `public_id` is the short random id that rides the pond's Reverb updates and
 * the public fetch; the auto-increment id never leaves the server.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duck_designs', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 16)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->jsonb('design');
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duck_designs');
    }
};
