<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every Bits transaction the extension reports (Part D, E2), one row per
 * Twitch transaction id. The unique id is what makes a mint idempotent: a
 * receipt sent twice, or replayed, finds its row and changes nothing.
 *
 * `outcome` is `minted`, or `unfulfilled` when Bits were spent and there was
 * nothing to mint (no pending mint, the design gone): those rows are the
 * list of purchases a person has to look at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extension_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id', 100)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('twitch_user_id', 64);
            $table->string('channel_id', 64)->nullable();
            $table->string('sku', 255);
            $table->unsignedInteger('bits')->nullable();
            $table->boolean('in_development')->default(false);
            $table->foreignId('duck_design_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('number')->nullable();
            $table->string('outcome', 20);
            $table->timestamp('created_at')->useCurrent();
            $table->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extension_transactions');
    }
};
