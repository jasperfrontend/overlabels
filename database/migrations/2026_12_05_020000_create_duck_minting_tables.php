<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Duck numbers and the pending mint (Part D, E1).
 *
 * - `duck_designs.number` / `minted_at`: set once, at the mint. Unique.
 * - `minted_duck_numbers`: every number ever minted, never deleted. A
 *   number here whose duck is gone is retired: it is never minted again.
 *   A ledger rather than a delete hook, because a design can also go by
 *   cascade (account erasure), which fires no model event.
 * - `duck_number_picks`: the viewer's number picks for their next mint,
 *   counted on the server so a reload changes nothing.
 * - `pending_mints`: "Mint it" on the website holds a number for an hour,
 *   until the extension turns it into a mint. Rows are kept after they
 *   close (replaced, minted) so the daily limit can count them. The partial
 *   unique index lets one open hold exist per number, whoever tries at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duck_designs', function (Blueprint $table) {
            $table->unsignedBigInteger('number')->nullable()->unique();
            $table->timestamp('minted_at')->nullable();
        });

        Schema::create('minted_duck_numbers', function (Blueprint $table) {
            $table->unsignedBigInteger('number')->primary();
            $table->timestamp('minted_at')->useCurrent();
        });

        Schema::create('duck_number_picks', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('passes')->default(0);
            $table->unsignedBigInteger('number')->nullable();
            $table->boolean('random')->default(false);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('pending_mints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('duck_design_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            $table->timestamp('expires_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        DB::statement('CREATE UNIQUE INDEX pending_mints_open_number_unique ON pending_mints (number) WHERE closed_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX pending_mints_open_user_unique ON pending_mints (user_id) WHERE closed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_mints');
        Schema::dropIfExists('duck_number_picks');
        Schema::dropIfExists('minted_duck_numbers');

        Schema::table('duck_designs', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn(['number', 'minted_at']);
        });
    }
};
