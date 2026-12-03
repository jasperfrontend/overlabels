<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_commands', function (Blueprint $table) {
            $table->dropColumn('hidden');
        });

        Schema::table('bot_aliases', function (Blueprint $table) {
            $table->dropColumn('hidden');
        });
    }

    public function down(): void
    {
        Schema::table('bot_commands', function (Blueprint $table) {
            $table->boolean('hidden')->default(false);
        });

        Schema::table('bot_aliases', function (Blueprint $table) {
            $table->boolean('hidden')->default(false);
        });
    }
};
