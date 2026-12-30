<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a new account did with the welcome dialog: which product card it
 * clicked, whether it went on to all products, whether it closed the dialog.
 * On the journey as well as on the account, because most accounts that click
 * and install nothing are deleted within days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signup_journeys', function (Blueprint $table) {
            $table->timestamp('dialog_card_at')->nullable();
            $table->string('dialog_card_slug', 80)->nullable();
            $table->timestamp('dialog_all_at')->nullable();
            $table->timestamp('dialog_dismissed_at')->nullable();
        });

        // The dialog's one button before the product cards led to the same
        // page. Its clicks are in the stored events, deleted accounts included.
        DB::statement(<<<'SQL'
            UPDATE signup_journeys SET dialog_all_at = clicked.at
            FROM (
                SELECT signup_journey_id, MIN(at) AS at
                FROM signup_journey_events
                WHERE kind = 'click' AND target = 'Go check out the products'
                GROUP BY signup_journey_id
            ) clicked
            WHERE signup_journeys.id = clicked.signup_journey_id
            SQL);
    }

    public function down(): void
    {
        Schema::table('signup_journeys', function (Blueprint $table) {
            $table->dropColumn(['dialog_card_at', 'dialog_card_slug', 'dialog_all_at', 'dialog_dismissed_at']);
        });
    }
};
