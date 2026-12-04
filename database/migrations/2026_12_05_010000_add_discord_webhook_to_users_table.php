<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Discord destination for notifications (Part N, N5). Its own columns and
 * not `preferences`, because preferences is serialised whole in places (the
 * admin user page) and a webhook URL is a credential: anyone holding it can
 * post into that channel. Encrypted at rest and hidden from serialisation.
 *
 * `discord_webhook_failed_at` is set when Discord answers 401 or 404: the
 * webhook is gone, nothing more is sent to it, and the streamer is told once.
 * Saving the URL again clears it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('discord_webhook_url')->nullable();
            $table->timestamp('discord_webhook_failed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['discord_webhook_url', 'discord_webhook_failed_at']);
        });
    }
};
