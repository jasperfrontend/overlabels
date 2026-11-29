<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The duck that swims when this person types !duck (Duck Designer): one of
 * their own saved designs, chosen with "Use this duck". Saving a design never
 * sets it. Deleting the design clears it (null = a random species again).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('active_duck_design_id')->nullable()->constrained('duck_designs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_duck_design_id');
        });
    }
};
