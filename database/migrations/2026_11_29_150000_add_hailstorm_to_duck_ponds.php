<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Duck'n Quack hailstorm (2026-11-29). When every duck left in a live
 * round is out of pops, `storm_at` is set a short warning ahead; from then on
 * the sky drops hail until one duck is left. `next_hail_at` is when the next
 * batch of hailstones is decided. Both are null outside a storm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duck_ponds', function (Blueprint $table) {
            $table->double('storm_at')->nullable();
            $table->double('next_hail_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('duck_ponds', function (Blueprint $table) {
            $table->dropColumn(['storm_at', 'next_hail_at']);
        });
    }
};
