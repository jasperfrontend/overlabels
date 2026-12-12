<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a channel's Chat Makes Art round is. One row per channel, standing
 * state like duck_ponds: the server is the referee, and every overlay on
 * screen loads this row and draws it. ChatArtService is the only writer.
 *
 * `state` is collecting | revealing | cooldown. While collecting, `shapes`
 * fills with one shape per chatter. `idle_until` is when the idle timer runs
 * out (Unix seconds, a double like every time here); while the gate is closed
 * the timer stands still and `idle_left` holds the seconds it still had.
 * `reveal_at` is when the reveal starts, and the round is over a fixed time
 * later (the timeline in formations.json). `seed` decides every random number
 * the renderer draws, so every overlay draws the same art.
 *
 * `formation_bag` is the shuffle bag of common formations still to come, and
 * `palette_turn` where palette rotation is; both carry from round to round.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_art_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('state', 16)->default('collecting');
            $table->unsignedInteger('number')->default(1);
            $table->unsignedInteger('seed');
            $table->json('palette');
            $table->json('shapes');
            $table->string('formation', 40)->nullable();
            $table->double('idle_until')->nullable();
            $table->double('idle_left')->nullable();
            // When the gate closed on a waiting stack: how often to look again
            // depends on how long it has been closed.
            $table->double('paused_at')->nullable();
            // When the formation name goes to chat (the hold of the reveal);
            // null once posted, or when nothing is to be posted.
            $table->double('announce_at')->nullable();
            $table->double('reveal_at')->nullable();
            $table->double('cooldown_until')->nullable();
            $table->double('next_check_at')->nullable();
            $table->json('formation_bag')->nullable();
            $table->unsignedInteger('palette_turn')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_art_rounds');
    }
};
