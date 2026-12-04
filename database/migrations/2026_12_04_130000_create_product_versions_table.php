<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The overlay documents of every shipped product version. Only the latest
 * document lives on disk, so without this table nothing remembers what an
 * older version shipped. One row per (slug, version, overlay ref); the
 * catalogue sync writes it and rewrites it when an Overlabels update changes
 * the shipped document without a version bump.
 *
 * The document is stored raw, ingredient placeholders included: an install
 * fills it with its own answers, exactly as RecipeInstaller does from disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained('recipes')->cascadeOnDelete();
            $table->string('slug', 50);
            $table->unsignedInteger('version');
            $table->string('overlay_ref', 100);
            $table->string('file');
            $table->longText('document');
            $table->char('source_hash', 64);
            $table->timestamps();

            $table->unique(['slug', 'version', 'overlay_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_versions');
    }
};
