<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Give !myduck and !showduck (Part D, E5) to every channel that already has
 * Duck'n Quack: the backfill half of the two-edit rule. They are install-only
 * verbs (BotBuiltin::INSTALL_ONLY), so "has Duck'n Quack" means "has the
 * product's own !duck row", the one installFor() writes.
 *
 * Like installFor(), a name the channel already uses for a command of its own
 * is skipped, so that command keeps working.
 *
 * Table names and the user-owned tables are literal, never models or
 * constants: a migration is dated, today's codebase is not.
 */
return new class extends Migration
{
    private const COMMANDS = ['myduck', 'showduck'];

    private const USER_OWNED_TABLES = ['bot_commands', 'bot_aliases', 'recipe_chat_triggers', 'list_appenders', 'list_meta_commands'];

    public function up(): void
    {
        $now = now();
        $seeded = 0;
        $skipped = 0;

        DB::table('bot_builtins')
            ->where('command', 'duck')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($now, &$seeded, &$skipped) {
                $insert = [];
                foreach ($rows as $row) {
                    foreach (self::COMMANDS as $command) {
                        if ($this->claimed((int) $row->user_id, $command)) {
                            $skipped++;

                            continue;
                        }
                        $insert[] = [
                            'user_id' => $row->user_id,
                            'command' => $command,
                            'permission_level' => 'everyone',
                            'enabled' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                // Unique on (user_id, command): a re-run changes nothing.
                if ($insert !== []) {
                    $seeded += DB::table('bot_builtins')->insertOrIgnore($insert);
                }
            });

        Log::info('Backfilled the duck card builtins.', ['seeded' => $seeded, 'skipped' => $skipped]);
    }

    public function down(): void
    {
        // Not reversible: uninstalling Duck'n Quack removes these rows, and a
        // fresh install adds them, so a rollback has nothing of its own to undo.
    }

    private function claimed(int $userId, string $command): bool
    {
        foreach (self::USER_OWNED_TABLES as $table) {
            if (DB::table($table)->where('user_id', $userId)->where('command', $command)->exists()) {
                return true;
            }
        }

        return false;
    }
};
