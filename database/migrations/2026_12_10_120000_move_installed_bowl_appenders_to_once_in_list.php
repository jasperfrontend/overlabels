<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Follower Bowling's `!bowl` is a queue: a viewer waits in line once, bowls,
 * and may join again. It shipped with the lifetime `per_chatter` rule, so a
 * viewer who had bowled once could never `!bowl` again. The manifest now
 * installs `once_in_list`; this moves the installs that already exist.
 *
 * Found by the appender id the install recorded (primitive_map
 * list_appenders.bowl), only for the install's own user, and only while the
 * row still has the rule the product gave it: a streamer who picked another
 * rule in the dialog keeps theirs. Idempotent.
 */
return new class extends Migration
{
    private const SLUGS = ['follower-bowling', 'follower_bowling'];

    public function up(): void
    {
        $this->move('per_chatter', 'once_in_list');
    }

    public function down(): void
    {
        $this->move('once_in_list', 'per_chatter');
    }

    private function move(string $from, string $to): void
    {
        $recipeIds = DB::table('recipes')->whereIn('slug', self::SLUGS)->pluck('id');

        if ($recipeIds->isEmpty()) {
            return;
        }

        DB::table('recipe_instances')
            ->whereIn('recipe_id', $recipeIds)
            ->select('id', 'user_id', 'primitive_map')
            ->chunkById(100, function ($instances) use ($from, $to) {
                foreach ($instances as $instance) {
                    $map = is_string($instance->primitive_map)
                        ? json_decode($instance->primitive_map, true)
                        : $instance->primitive_map;
                    $appenderId = is_array($map) ? ($map['list_appenders']['bowl'] ?? null) : null;

                    if (! is_numeric($appenderId)) {
                        continue;
                    }

                    DB::table('list_appenders')
                        ->where('id', (int) $appenderId)
                        ->where('user_id', $instance->user_id)
                        ->where('dedup_policy', $from)
                        ->update(['dedup_policy' => $to]);
                }
            });
    }
};
