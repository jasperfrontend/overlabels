<?php

namespace App\Services\Ducks\Extension;

use App\Events\DuckPondUpdated;
use App\Models\BotChatOutbox;
use App\Models\User;
use App\Services\BotModeratedChannels;
use App\Services\Ducks\DuckProduct;
use App\Services\Ducks\DuckService;
use App\Services\Ducks\MintedDucks;

/**
 * What a channel sees when a viewer mints a duck in it (Part D, E4).
 *
 * - One chat line, written by the server and spoken by the bot, only where
 *   the bot is enabled AND a moderator (it carries a link). Unknown mod
 *   status posts nothing, the Overload Report's rule.
 * - A mint splash in that channel's pond: a `duck.updated` carrying `mint`,
 *   which the pond plays as the confetti it already draws for a winner.
 *   Only where Duck'n Quack is installed; nothing listens anywhere else.
 *
 * A channel that is not an Overlabels account gets neither. Called once per
 * fresh mint, never for a replayed receipt.
 */
final class MintAnnouncement
{
    public static function send(?string $channelId, User $viewer, int $number, int $bits): void
    {
        $broadcaster = $channelId === null || $channelId === '' ? null : User::where('twitch_id', $channelId)->first();
        if ($broadcaster === null) {
            return;
        }

        if ($broadcaster->bot_enabled && app(BotModeratedChannels::class)->moderates((string) $broadcaster->twitch_id) === true) {
            BotChatOutbox::create([
                'user_id' => $broadcaster->id,
                'message' => self::line($viewer, $number, $bits),
            ]);
        }

        if (DuckProduct::installedFor($broadcaster)) {
            DuckPondUpdated::dispatch((string) $broadcaster->twitch_id, [], mint: ['number' => $number, 'at' => DuckService::now()]);
        }
    }

    public static function line(User $viewer, int $number, int $bits): string
    {
        $name = $viewer->name ?: 'Someone';

        return "{$name} just minted duck #".number_format($number)." here for {$bits} Bits! ".MintedDucks::cardUrl($number);
    }
}
