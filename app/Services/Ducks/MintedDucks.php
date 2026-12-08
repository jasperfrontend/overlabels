<?php

namespace App\Services\Ducks;

use App\Models\DuckDesign;

/**
 * Which numbers have a card (Part D, E5), the one rule the card page and the
 * bot's `!showduck` / `!myduck` share: a minted duck that still exists.
 *
 * Unknown, blocked and retired numbers (minted once, the duck since gone) are
 * all simply "no card", and every caller answers them the same way, so a
 * number's history can never be read off the answer.
 */
final class MintedDucks
{
    public static function find(int $number): ?DuckDesign
    {
        if ($number < DuckNumbers::MIN || $number > DuckNumbers::MAX || DuckNumbers::isBlocked($number)) {
            return null;
        }

        return DuckDesign::with('user:id,name')->where('number', $number)->whereNotNull('minted_at')->first();
    }

    /**
     * The switch-over (Part D, E7): once on, only a minted duck swims, so
     * "Use this duck" takes minted ducks only and an unminted design that was
     * already picked stops swimming. Nothing is grandfathered (Jasper,
     * 2026-12-04: the only unminted ducks are his own). Off until the
     * extension is live, because before that nobody could mint.
     */
    public static function required(): bool
    {
        return (bool) config('services.twitch_extension.mint_required');
    }

    /** The short host that serves a card at `/<n>` (RestrictDuckCardsHost). */
    public const CARDS_HOST = 'ducks.cards';

    /**
     * The link to a duck's card, for chat: `https://ducks.cards/<n>` once the
     * short links are switched on (`app.ducks_cards_links`), else the card's
     * page on this site. The one place the bot's lines get it from.
     */
    public static function cardUrl(int $number): string
    {
        return config('app.ducks_cards_links')
            ? 'https://'.self::CARDS_HOST.'/'.$number
            : route('ducks.minted.show', $number);
    }
}
