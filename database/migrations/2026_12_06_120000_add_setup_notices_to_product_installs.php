<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The unfinished-setup reminder and the "fully set up" reward
 * (ProductSetupNotices). One reminder and one reward per install, stamped so
 * neither is ever sent twice.
 *
 * `predates_setup_notices` marks every install that exists today. One of them
 * already finished is closed quietly the first time it is checked: a "fully
 * set up" notice and a chat line weeks after the fact would come out of
 * nowhere. One still unfinished loses the mark and is treated like a new
 * install from then on, reminder and reward included.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_installs', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->boolean('predates_setup_notices')->default(false);
        });

        DB::table('product_installs')->update(['predates_setup_notices' => true]);
    }

    public function down(): void
    {
        Schema::table('product_installs', function (Blueprint $table) {
            $table->dropColumn(['reminded_at', 'completed_at', 'predates_setup_notices']);
        });
    }
};
