<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sheens (Part D, E6): the sheen a viewer picks for a duck and the border
 * colour around its feet. Chosen with "Mint it" (held on the pending mint)
 * and written onto the design at the mint, after which neither changes.
 *
 * Null on a minted duck means the plain look from before sheens existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duck_designs', function (Blueprint $table) {
            $table->string('sheen', 32)->nullable()->after('minted_at');
            $table->string('outline_color', 7)->nullable()->after('sheen');
        });
        Schema::table('pending_mints', function (Blueprint $table) {
            $table->string('sheen', 32)->nullable()->after('number');
            $table->string('outline_color', 7)->nullable()->after('sheen');
        });
    }

    public function down(): void
    {
        Schema::table('pending_mints', fn (Blueprint $table) => $table->dropColumn(['sheen', 'outline_color']));
        Schema::table('duck_designs', fn (Blueprint $table) => $table->dropColumn(['sheen', 'outline_color']));
    }
};
