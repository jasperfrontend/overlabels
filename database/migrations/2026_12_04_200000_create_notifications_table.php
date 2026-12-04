<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel's stock notifications table plus two columns.
 *
 * `kind` is what a notification IS (removal_notice, product_update...). Every
 * notification is one class here, so the stock `type` column would hold the
 * same class name on every row and nothing could filter on it - and the
 * 90-day prune has to skip removal and ban notices.
 *
 * `acknowledged_at` is the removal notice's proof of delivery: the moment its
 * owner ticked "I have read and understood this notice".
 *
 * The table is polymorphic with no foreign key, so nothing cascades on account
 * erasure: UserDeletionService deletes a user's rows itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->string('kind', 40);
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
