<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a new account does in the dashboard before its first install, so a
 * signup that leaves without doing anything is seen instead of only being
 * swept away. See App\Support\SignupJourneys.
 *
 * user_id is nulled on delete, never cascaded: the sweep erasing an idle
 * account is exactly the case this exists to count, so the row outlives the
 * account with nothing left on it that says whose it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_journeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_up_at')->index();
            // The furthest WelcomeFunnel step: null (dashboard only), listing, product.
            $table->string('furthest_step', 16)->nullable();
            $table->string('product_slug', 80)->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            // When the tab was last closed or hidden; cleared when it comes back.
            $table->timestamp('left_at')->nullable();
            $table->unsignedBigInteger('active_ms')->default(0);
            $table->unsignedInteger('event_count')->default(0);
            $table->timestamps();
        });

        Schema::create('signup_journey_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signup_journey_id')->constrained('signup_journeys')->cascadeOnDelete();
            $table->timestamp('at');
            $table->string('kind', 16);
            $table->string('route', 120)->nullable();
            $table->string('target', 80)->nullable();
            $table->string('href', 160)->nullable();
            $table->integer('value')->nullable();

            $table->index(['signup_journey_id', 'at']);
            $table->index('at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_journey_events');
        Schema::dropIfExists('signup_journeys');
    }
};
