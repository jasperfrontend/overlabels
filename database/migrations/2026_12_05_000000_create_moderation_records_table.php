<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The minimal moderation record (Part N, N4): one row per removal or ban
 * notice, keyed by Twitch id and NOT by user id, so it survives the account
 * being erased. That is the point of it: a "final warning" stays true for
 * someone who deletes their account and signs up again with the same Twitch
 * account. The admin panel shows "warned before" from it; it never blocks a
 * sign-up.
 *
 * Only the Twitch id, the kind, the rule and the date. No content, no name, no
 * facts. Admins only, pruned after two years like the admin audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_records', function (Blueprint $table) {
            $table->id();
            $table->string('twitch_id', 64);
            $table->string('kind', 40);
            $table->string('rule', 300);
            $table->timestamp('created_at')->useCurrent();

            $table->index('twitch_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_records');
    }
};
