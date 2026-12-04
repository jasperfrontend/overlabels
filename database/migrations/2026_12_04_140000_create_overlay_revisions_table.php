<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The history of every overlay: one row per saved state, append-only.
 *
 * A state is the overlay's source (head, html, css, and an alert's spoken and
 * chat lines, and its metadata: a Builder overlay's layout, a block's span)
 * plus its own control list, with the values of the controls the
 * streamer sets. Controls that hold live state (counters, timers, anything a
 * service feeds) are kept by definition only, never their value.
 *
 * `edited` says whether this state descends from the streamer's own work, set
 * by who wrote it, never by comparing text. See docs/private/product-versioning.md,
 * sections 4.2 and 4.3.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overlay_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('overlay_template_id')->constrained('overlay_templates')->cascadeOnDelete();
            $table->string('author', 20);
            $table->boolean('edited')->default(false);
            $table->foreignId('product_version_id')->nullable()->constrained('product_versions')->nullOnDelete();
            $table->string('note')->nullable();
            $table->longText('head')->nullable();
            $table->longText('html')->nullable();
            $table->longText('css')->nullable();
            $table->text('tts_message')->nullable();
            $table->text('chat_message')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->jsonb('controls');
            $table->char('state_hash', 64);
            $table->timestamp('created_at')->nullable();

            $table->index(['overlay_template_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overlay_revisions');
    }
};
