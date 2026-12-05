<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\DuckDesign;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckService;
use App\Services\Ducks\DuckSheens;
use App\Services\Ducks\DuckSupport;
use App\Services\Ducks\MintedDucks;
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
            'action' => 'required|string|in:join,pop,quack,myduck,showduck',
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

        // The two card verbs (Part D, E5) only talk: they never put a duck in the pond.
        if ($data['action'] === 'myduck') {
            return response()->json(['reply' => self::myDuckReply($data['chatter_id'], $data['chatter_display_name'])]);
        }
        if ($data['action'] === 'showduck') {
            return response()->json(['reply' => self::showDuckReply($data['args'] ?? '', $data['chatter_display_name'])]);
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

    /**
     * `!myduck`: the card of the chatter's swimming duck, or an invite to
     * design one when there is no card to show (no account, no duck, or a
     * duck that swims without being minted).
     */
    public static function myDuckReply(string $chatterId, string $displayName): string
    {
        $design = DuckDesign::whereKey(User::where('twitch_id', $chatterId)->value('active_duck_design_id'))->first();

        if ($design?->number !== null && MintedDucks::find($design->number) !== null) {
            return "@{$displayName} your duck is #".number_format($design->number).' ('.DuckSheens::worn($design)['name'].'): '.MintedDucks::cardUrl($design->number);
        }

        return "@{$displayName} you have no minted duck yet. Design yours at ".route('ducks.designer').' and mint it in the Overlabels extension.';
    }

    /**
     * `!showduck <n>`: that duck's card. A number without a card (unknown,
     * blocked, retired) gets the same answer as any other, like the page.
     */
    public static function showDuckReply(string $args, string $displayName): string
    {
        $word = ltrim(strtok(trim($args), ' ') ?: '', '#');
        $digits = str_replace([',', '.'], '', $word);
        if ($digits === '' || ! ctype_digit($digits) || strlen($digits) > 13) {
            return "@{$displayName} which duck? Try !showduck 455";
        }

        $number = (int) $digits;
        $design = MintedDucks::find($number);
        if ($design === null) {
            return "@{$displayName} there is no duck #".number_format($number).'.';
        }

        return 'Duck #'.number_format($number).' ('.DuckSheens::worn($design)['name'].') minted by '.($design->user->name ?? 'someone').': '.MintedDucks::cardUrl($number);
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
