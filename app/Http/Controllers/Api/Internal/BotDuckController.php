<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use App\Services\Ducks\DuckSupport;
use App\Services\ViewerErasureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The one door for Duck'n Quack's chat commands, relayed by the bot as
 * `action` join / pop / quack (`!duck`, `!pop [left|right]`, `!quack`).
 *
 * The bot is a thin relay and the server is the referee: DuckService decides
 * everything. The reply is always null - the game speaks on the overlay, never
 * in chat, and a command that does nothing (an empty magazine, a quack on its
 * cooldown, no round on) is ignored silently, because a reply per ignored
 * command would itself be spam.
 *
 * No server-side cooldown here, and the bot runs these three without its
 * channel cooldown too (decided 2026-11-28): the game's own limits already
 * bound a spammer - one duck per chatter, a few pops a round, three quacks a
 * round five seconds apart - and a cooldown would drop most of a busy chat's
 * pops before the game ever saw them.
 */
class BotDuckController extends Controller
{
    public function __construct(
        private readonly DuckService $ducks,
        private readonly DuckSupport $support,
        private readonly ViewerErasureService $erasures,
    ) {}

    public function store(Request $request, string $login): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|string|in:join,pop,quack',
            'chatter_id' => 'required|string|max:32',
            'chatter_login' => 'required|string|max:64',
            'chatter_display_name' => 'required|string|max:64',
            'args' => 'nullable|string|max:60',
        ]);

        $user = $this->resolveUser($login);
        if (! $user) {
            return response()->json(['error' => 'channel not found'], 404);
        }

        $installed = ExternalIntegration::where('user_id', $user->id)
            ->where('service', DuckPondGate::SERVICE)
            ->where('enabled', true)
            ->exists();

        // Not installed, switched off with `!ol duck disable`, or a viewer who
        // asked to be forgotten (never stored again): nothing, silently.
        if (! $installed || $this->erasures->isSuppressed($data['chatter_id'])) {
            return response()->json(['reply' => null]);
        }

        // A chatter joining (or popping or quacking without a duck, which
        // joins first) starts with their sub tier's pops. Looked up only when
        // a duck is about to be made: Helix is never asked on an ordinary pop
        // or quack.
        $needsDuck = $data['action'] === 'join'
            || (in_array($data['action'], ['pop', 'quack'], true) && ! $this->ducks->hasDuck($user, $data['chatter_login']));
        if ($needsDuck) {
            $pops = $this->support->startingPops($user, $data['chatter_id']);
            $this->ducks->join($user, $data['chatter_login'], $data['chatter_display_name'], $data['chatter_id'], $pops);
        }

        match ($data['action']) {
            'join' => null,
            'pop' => $this->ducks->pop($user, $data['chatter_login'], $data['chatter_display_name'], self::side($data['args'] ?? '')),
            'quack' => $this->ducks->quack($user, $data['chatter_login']),
        };

        return response()->json(['reply' => null]);
    }

    /** `left` / `l` and `right` / `r`; anything else lets SaveFellowDucks() pick. */
    public static function side(string $args): ?int
    {
        return match (strtolower(strtok(trim($args), ' ') ?: '')) {
            'left', 'l' => -1,
            'right', 'r' => 1,
            default => null,
        };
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
