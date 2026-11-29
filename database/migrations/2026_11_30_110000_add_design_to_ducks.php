<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A duck in the pond that is a viewer's own design (Duck Designer): the
 * design's public id, set when the duck joins from the chatter's active
 * design. Only this short id rides Reverb; every pond fetches the design
 * once and draws it. Null = the random `species`, which stays as the
 * fallback while a design loads or if it is gone.
 *
 * No foreign key on purpose: a duck already swimming keeps its looks until
 * it leaves, even if its owner deletes the design mid-round.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ducks', function (Blueprint $table) {
            $table->string('design_public_id', 16)->nullable()->after('species');
        });
    }

    public function down(): void
    {
        Schema::table('ducks', function (Blueprint $table) {
            $table->dropColumn('design_public_id');
        });
    }
};
