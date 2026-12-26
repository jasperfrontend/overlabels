<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a new account first built an overlay itself, so it no longer counts
 * as void. Its own column because the overlay goes when the account does,
 * and the journey stays. See App\Support\SignupJourneys::builtOverlay().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signup_journeys', function (Blueprint $table) {
            $table->timestamp('overlay_built_at')->nullable();
        });

        // Sign-ups from before this column: the first overlay they made in
        // their first 48 hours that is not a copy, not from an install and not
        // the Alerts overlay. Whose account is gone stays as it was.
        DB::statement(<<<'SQL'
            UPDATE signup_journeys SET overlay_built_at = built.at
            FROM (
                SELECT journey.id, MIN(overlay.created_at) AS at
                FROM signup_journeys journey
                JOIN users ON users.id = journey.user_id
                JOIN overlay_templates overlay ON overlay.owner_id = users.id
                WHERE journey.installed_at IS NULL
                    AND overlay.fork_of_id IS NULL
                    AND overlay.id IS DISTINCT FROM users.alerts_overlay_id
                    AND overlay.created_at <= journey.signed_up_at + INTERVAL '48 hours'
                GROUP BY journey.id
            ) built
            WHERE signup_journeys.id = built.id
            SQL);
    }

    public function down(): void
    {
        Schema::table('signup_journeys', function (Blueprint $table) {
            $table->dropColumn('overlay_built_at');
        });
    }
};
