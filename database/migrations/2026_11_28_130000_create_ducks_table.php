<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ducks in a channel's Duck'n Quack pond, one row per duck. Standing
 * state, not history, like tower_blocks: the server is the referee, and every
 * pond on screen loads these rows and draws them.
 *
 * A duck's position is never stored. `start_x`, `speed`, `direction` and
 * `spawned_at` are the inputs to DuckMotion (PHP) and duckMotion.ts, which
 * both compute where the duck is at any moment. `spawned_at` is Unix seconds
 * as a double, because the formula works in seconds and millisecond
 * precision matters to where a waddling duck is.
 *
 * One duck per chatter per pond (the unique index); DuckService is the only
 * writer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ducks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('chatter_twitch_id', 32)->nullable();
            $table->string('chatter_login', 64);
            $table->string('chatter_display_name', 64);
            $table->unsignedSmallInteger('species');
            $table->double('start_x');
            $table->double('speed');
            $table->smallInteger('direction');
            $table->double('spawned_at');
            $table->timestamps();

            $table->unique(['user_id', 'chatter_login']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ducks');
    }
};
