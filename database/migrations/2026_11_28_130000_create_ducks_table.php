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
 * writer. `pops` and `hit_at` are the duck's game state; DuckPhysics decides
 * every pop the moment it happens.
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
            // Pops in the magazine. Everyone starts with at least 1.
            $table->unsignedSmallInteger('pops')->default(1);
            // When a ball lands on this duck (Unix seconds), decided at the
            // moment of the pop and possibly a moment in the future. Null =
            // still in play. A duck with a hit_at is never targeted again:
            // the first ball decided wins.
            $table->double('hit_at')->nullable();
            // When its leave timer runs out and it swims off (Unix seconds).
            // Every activity (join, pop, quack) pushes it back; a deadline,
            // not a countdown, so the ponds can draw the swim-off themselves.
            $table->double('leaves_at');
            // Quacks left this round, and when it last quacked (the cooldown,
            // and how long the pond shows QUACK).
            $table->unsignedSmallInteger('quacks_left')->default(3);
            $table->double('last_quack_at')->nullable();
            // A fake duck (`!ol duck spawn`): simulated by the server, which
            // acts for it at `next_act_at`. Its login can never be a real
            // Twitch login (it carries a colon), so it never collides with one.
            $table->boolean('is_fake')->default(false);
            $table->double('next_act_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'chatter_login']);
        });

        // One per channel: where the round is. Standing state like the ducks.
        // `state` is resting | starting | live | champion; `state_until` is when
        // a countdown or the champion's celebration ends. `next_check_at` is the
        // one evaluation already scheduled, so a burst of actions schedules one.
        Schema::create('duck_ponds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('state', 16)->default('resting');
            $table->double('state_until')->nullable();
            $table->unsignedInteger('round')->default(0);
            $table->unsignedBigInteger('champion_duck_id')->nullable();
            $table->double('next_check_at')->nullable();
            // `!ol duck stop`: no round starts by itself until `!ol duck start`.
            $table->boolean('paused')->default(false);
            // When auto-spawn next adds fake ducks; null while it is off.
            $table->double('next_spawn_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duck_ponds');
        Schema::dropIfExists('ducks');
    }
};
