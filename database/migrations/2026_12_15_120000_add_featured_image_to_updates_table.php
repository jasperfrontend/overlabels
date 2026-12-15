<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The one optional image a post on /updates opens with: its URL on the images
 * disk, stored whole like overlay_templates.screenshot_url.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('updates', function (Blueprint $table) {
            $table->string('featured_image', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('updates', function (Blueprint $table) {
            $table->dropColumn('featured_image');
        });
    }
};
