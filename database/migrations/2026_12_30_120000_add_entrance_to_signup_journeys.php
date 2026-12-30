<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which page a sign-up was heading to when it logged in for the first time,
 * and when it first opened a product's install page. On the journey rather
 * than the user, so the funnel can still count an account the idle sweep
 * erased. See App\Support\SignupJourneys::signedUp().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signup_journeys', function (Blueprint $table) {
            $table->string('entry_route', 120)->nullable();
            $table->string('entry_slug', 80)->nullable();
            $table->timestamp('install_page_at')->nullable();
        });

        // Sign-ups from before these columns: the first page their browser
        // reported is where they landed. The product is not in that event,
        // so entry_slug stays empty for them.
        DB::statement(<<<'SQL'
            UPDATE signup_journeys SET entry_route = landed.route
            FROM (
                SELECT DISTINCT ON (signup_journey_id) signup_journey_id, route
                FROM signup_journey_events
                WHERE kind = 'view' AND route IS NOT NULL
                ORDER BY signup_journey_id, at, id
            ) landed
            WHERE signup_journeys.id = landed.signup_journey_id
            SQL);

        DB::statement(<<<'SQL'
            UPDATE signup_journeys SET install_page_at = opened.at
            FROM (
                SELECT signup_journey_id, MIN(at) AS at
                FROM signup_journey_events
                WHERE kind = 'view' AND route = 'products.manage'
                GROUP BY signup_journey_id
            ) opened
            WHERE signup_journeys.id = opened.signup_journey_id
            SQL);
    }

    public function down(): void
    {
        Schema::table('signup_journeys', function (Blueprint $table) {
            $table->dropColumn(['entry_route', 'entry_slug', 'install_page_at']);
        });
    }
};
