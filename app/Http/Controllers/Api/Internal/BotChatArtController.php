<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ChatArt\ChatArtService;
use App\Services\ViewerErasureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The one door for Chat Makes Art, relayed by the bot for command map
 * entries of `type: chat_art` (the streamer's own word, `!shape` by default).
 *
 * The bot is a thin relay: it sends the chatter and the words after the
 * command, and ChatArtService parses, validates and referees. The reply is
 * always null: the art speaks on the overlay, and a shape that does nothing
 * (a wrong command, a shape over the limit, a closed gate, a reveal running) is
 * ignored silently (D4), because a reply per ignored command is itself spam.
 *
 * No cooldown anywhere: the shapes per chatter per stack are the real limit,
 * and a channel cooldown would drop most of a busy chat's shapes.
 */
class BotChatArtController extends Controller
{
    public function __construct(
        private readonly ChatArtService $art,
        private readonly ViewerErasureService $erasures,
    ) {}

    public function store(Request $request, string $login): JsonResponse
    {
        $data = $request->validate([
            'chatter_id' => 'required|string|max:32',
            'chatter_login' => 'required|string|max:64',
            'chatter_display_name' => 'required|string|max:64',
            'args' => 'nullable|string|max:60',
        ]);

        $user = $this->resolveUser($login);
        if (! $user) {
            return response()->json(['error' => 'channel not found'], 404);
        }

        $installed = $this->art->integration($user)?->enabled ?? false;

        // Not installed, or a viewer who asked to be forgotten: nothing, silently.
        if ($installed && ! $this->erasures->isSuppressed($data['chatter_id'])) {
            $this->art->addShape($user, $data['chatter_login'], $data['args'] ?? '');
        }

        return response()->json(['reply' => null]);
    }

    private function resolveUser(string $login): ?User
    {
        $login = strtolower($login);

        return User::where('bot_enabled', true)
            ->whereNotNull('twitch_data')
            ->get()
            ->first(fn (User $u) => strtolower($u->twitch_data['login'] ?? '') === $login);
    }
}
