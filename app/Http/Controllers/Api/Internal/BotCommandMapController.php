<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\BotAlias;
use App\Models\BotBuiltin;
use App\Models\BotCommand;
use App\Models\ExternalIntegration;
use App\Models\ListAppender;
use App\Models\ListMetaCommand;
use App\Models\RecipeChatTrigger;
use App\Models\User;
use App\Services\ChatArt\ChatArtService;
use Illuminate\Http\JsonResponse;

class BotCommandMapController extends Controller
{
    /**
     * Return the enabled command set for every opted-in user, keyed by
     * lowercased Twitch login. Each entry carries a "type" so the bot can
     * route to the right dispatch path: hardcoded JS handler for builtins,
     * POST to the fire endpoint for custom commands.
     *
     * Shape:
     *
     *   {
     *     "jasperdiscovers": [
     *       { "command": "control",  "permission_level": "everyone",   "type": "builtin"        },
     *       { "command": "distance", "permission_level": "everyone",   "type": "custom"         },
     *       { "command": "w",        "permission_level": "moderator",  "type": "alias",         "target_template": "increment wins {1}" },
     *       { "command": "flip",     "permission_level": "everyone",   "type": "recipe_trigger" },
     *       { "command": "raffle",   "permission_level": "everyone",   "type": "list_append"    },
     *       { "command": "list",     "permission_level": "moderator",  "type": "list_meta"      },
     *       { "command": "shape",    "permission_level": "everyone",   "type": "chat_art"       }
     *     ]
     *   }
     *
     * Resolution order on command-name collision:
     *   builtin > custom > alias > recipe_trigger > list_append > list_meta > chat_art.
     * Validation at save / install time should refuse colliding rows, but enforcing
     * the order here keeps the bot deterministic if a stale row sneaks through.
     *
     * Aliases carry an extra `target_template` field with positional placeholders
     * {1}, {2}, ..., {*}. The bot substitutes args at fire time and re-dispatches
     * the resulting command through its normal routing (one hop only).
     */
    public function index(): JsonResponse
    {
        $users = User::where('bot_enabled', true)
            ->whereNotNull('twitch_data')
            ->with(['botBuiltins' => fn ($q) => $q->where('enabled', true)])
            ->get();

        $customByUser = BotCommand::where('enabled', true)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $aliasesByUser = BotAlias::where('enabled', true)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $triggersByUser = RecipeChatTrigger::where('enabled', true)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $appendersByUser = ListAppender::where('enabled', true)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $metaCommandsByUser = ListMetaCommand::where('enabled', true)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $artByUser = ExternalIntegration::where('service', ChatArtService::SERVICE)
            ->where('enabled', true)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $map = [];

        foreach ($users as $user) {
            $login = $user->twitch_data['login'] ?? null;
            if (! $login) {
                continue;
            }

            $entries = $user->botBuiltins
                ->map(fn (BotBuiltin $c) => [
                    'command' => $c->command,
                    'permission_level' => $c->permission_level,
                    'type' => 'builtin',
                ])
                ->values()
                ->all();

            $claimed = array_column($entries, 'command');

            foreach ($customByUser->get($user->id, collect()) as $expr) {
                if (in_array($expr->command, $claimed, true)) {
                    continue;
                }
                $entries[] = [
                    'command' => $expr->command,
                    'permission_level' => $expr->permission_level,
                    'type' => 'custom',
                ];
                $claimed[] = $expr->command;
            }

            foreach ($aliasesByUser->get($user->id, collect()) as $alias) {
                if (in_array($alias->command, $claimed, true)) {
                    continue;
                }
                $entries[] = [
                    'command' => $alias->command,
                    'permission_level' => $alias->permission_level,
                    'type' => 'alias',
                    'target_template' => $alias->target_template,
                    // Aliases have no fire endpoint, so the bot enforces cooldown
                    // using this value (other types ride either server-side cooldown
                    // or the bot's hardcoded default; aliases need explicit data).
                    'cooldown_seconds' => $alias->cooldown_seconds,
                ];
                $claimed[] = $alias->command;
            }

            foreach ($triggersByUser->get($user->id, collect()) as $trigger) {
                if (in_array($trigger->command, $claimed, true)) {
                    continue;
                }
                $entries[] = [
                    'command' => $trigger->command,
                    'permission_level' => $trigger->permission_level,
                    'type' => 'recipe_trigger',
                ];
                $claimed[] = $trigger->command;
            }

            foreach ($appendersByUser->get($user->id, collect()) as $appender) {
                if (in_array($appender->command, $claimed, true)) {
                    continue;
                }
                $entries[] = [
                    'command' => $appender->command,
                    'permission_level' => $appender->permission_level,
                    'type' => 'list_append',
                ];
                $claimed[] = $appender->command;
            }

            $meta = $metaCommandsByUser->get($user->id);
            if ($meta && ! in_array($meta->command, $claimed, true)) {
                // Announce 'everyone' so the bot relays every chatter's
                // !list invocation to us; per-action gating runs server
                // side against OptionSet->chat_permissions. If we kept
                // the old moderator+ pre-gate here, viewers couldn't
                // even hit the actions a streamer has opened up to them
                // (random / search / searchall / etc).
                $entries[] = [
                    'command' => $meta->command,
                    'permission_level' => 'everyone',
                    'type' => 'list_meta',
                ];
                $claimed[] = $meta->command;
            }

            // Chat Makes Art: the streamer's own word (D9). The bot relays
            // the chatter and the words after it to the chat-art door, without
            // its channel cooldown; the server parses and referees.
            $art = $artByUser->get($user->id);
            $artWord = $art?->settings['command'] ?? null;
            if (is_string($artWord) && $artWord !== '' && ! in_array($artWord, $claimed, true)) {
                $entries[] = [
                    'command' => $artWord,
                    'permission_level' => 'everyone',
                    'type' => 'chat_art',
                ];
            }

            $map[strtolower($login)] = $entries;
        }

        return response()->json(['channels' => $map]);
    }
}
