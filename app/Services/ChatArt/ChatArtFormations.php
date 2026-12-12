<?php

namespace App\Services\ChatArt;

use Illuminate\Validation\ValidationException;

/**
 * Which formation a finished stack flies into, and what chat is told.
 *
 * Each round rolls the enabled rare formations first, each with its own odds
 * (1 in `odds`, independently, in catalogue order; the first hit wins). When
 * none hits, the next formation comes out of a shuffle bag of the enabled
 * common formations: every one of them once, in a shuffled order, before any
 * repeats. The bag lives on the channel's round row, so it survives rounds.
 *
 * Settings keys on the integration row:
 * - `formations_enabled`: formation ids, rare ones included. Absent means all.
 * - `announce`: whether the formation's name goes to chat. Default on.
 */
final class ChatArtFormations
{
    public const bool DEFAULT_ANNOUNCE = true;

    /**
     * Formations rounds can pick, the catalogue order kept. Candidates (the
     * scrubber's) are never picked. Never without a common formation: a list
     * with none falls back to every formation.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array{id: string, name: string, rarity: string, odds?: int}>
     */
    public static function enabled(array $settings): array
    {
        $playable = array_values(array_filter(ChatArtCatalogue::formations(), fn (array $f) => in_array($f['rarity'], ['common', 'rare'], true)));
        $ids = $settings['formations_enabled'] ?? null;
        if (! is_array($ids)) {
            return $playable;
        }
        $enabled = array_values(array_filter($playable, fn (array $f) => in_array($f['id'], $ids, true)));

        return array_filter($enabled, fn (array $f) => $f['rarity'] === 'common') === [] ? $playable : $enabled;
    }

    /**
     * The formation for a finished stack, and the bag to store.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<string>|null  $bag
     * @param  callable(int, int): int  $randomInt  inclusive, like Randomizer::getInt
     * @return array{0: string, 1: list<string>}
     */
    public static function pick(array $settings, ?array $bag, callable $randomInt): array
    {
        $enabled = self::enabled($settings);

        foreach ($enabled as $f) {
            if ($f['rarity'] === 'rare' && ($f['odds'] ?? 0) > 1 && $randomInt(1, $f['odds']) === 1) {
                return [$f['id'], $bag ?? []];
            }
        }

        $commons = array_column(array_filter($enabled, fn (array $f) => $f['rarity'] === 'common'), 'id');
        // A formation switched off since the bag was filled is left out of it.
        $bag = array_values(array_filter($bag ?? [], fn ($id) => in_array($id, $commons, true)));
        if ($bag === []) {
            $bag = self::shuffled($commons, $randomInt);
        }
        $picked = array_shift($bag);

        // Refilled as it empties, while the formation just taken is known, so
        // a new bag never opens with the one the last bag ended on.
        if ($bag === []) {
            $bag = self::shuffled($commons, $randomInt);
            if (count($bag) > 1 && $bag[0] === $picked) {
                [$bag[0], $bag[1]] = [$bag[1], $bag[0]];
            }
        }

        return [$picked, $bag];
    }

    /**
     * What the bot says when the formation shows. A rare find gets its odds.
     *
     * @param  array{id: string, name: string, rarity: string, odds?: int}  $formation
     */
    public static function announcement(array $formation): string
    {
        if ($formation['rarity'] === 'rare' && isset($formation['odds'])) {
            return "Chat just found the {$formation['name']}! That's a 1 in {$formation['odds']} chance, well done!";
        }

        return "Chat made the {$formation['name']}.";
    }

    /** @param  array<string, mixed>  $settings */
    public static function announces(array $settings): bool
    {
        $announce = $settings['announce'] ?? self::DEFAULT_ANNOUNCE;

        return is_bool($announce) ? $announce : self::DEFAULT_ANNOUNCE;
    }

    /**
     * Settings with a new list of enabled formations. At least one common
     * formation must stay on: a round always needs something to become.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<mixed>  $ids
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function withEnabled(array $settings, array $ids): array
    {
        $playable = array_filter(ChatArtCatalogue::formations(), fn (array $f) => in_array($f['rarity'], ['common', 'rare'], true));
        $known = array_column($playable, 'id');
        $commons = array_column(array_filter($playable, fn (array $f) => $f['rarity'] === 'common'), 'id');
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => in_array($id, $known, true))));
        if (array_intersect($ids, $commons) === []) {
            throw ValidationException::withMessages(['formations_enabled' => 'Keep at least one formation that is not rare switched on.']);
        }
        $settings['formations_enabled'] = $ids;

        return $settings;
    }

    /**
     * Fisher-Yates with the service's random source.
     *
     * @param  list<string>  $ids
     * @param  callable(int, int): int  $randomInt
     * @return list<string>
     */
    private static function shuffled(array $ids, callable $randomInt): array
    {
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = $randomInt(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }

        return $ids;
    }
}
