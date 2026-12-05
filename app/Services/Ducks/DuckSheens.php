<?php

namespace App\Services\Ducks;

use App\Models\DuckDesign;
use App\Models\User;

/**
 * The sheen catalogue (Part D, E6), controlled by Overlabels and never by a
 * streamer. A sheen is a foil pattern, nothing else (Jasper, 2026-12-04); the
 * border colour around the duck's feet is the viewer's own pick, made with the
 * sheen before the mint and fixed by it.
 *
 * `pattern` is the index the card's foil shader and the pond read, in the
 * card prototype's order; a sheen's key never changes once a duck wears it.
 *
 * The closet: every v1 sheen is free, so every viewer's closet holds all of
 * them. How sheens are earned beyond that, and whether the extension sells
 * them, is not decided; the closet is the one place that answer goes.
 */
final class DuckSheens
{
    public const array CATALOGUE = [
        'smooth' => ['name' => 'Smooth', 'pattern' => 0],
        'pillar_beams' => ['name' => 'Pillar beams', 'pattern' => 1],
        'crosshatch' => ['name' => 'Crosshatch', 'pattern' => 2],
        'cracked_ice' => ['name' => 'Cracked ice', 'pattern' => 3],
        'glitter' => ['name' => 'Glitter', 'pattern' => 4],
        'water_ripple' => ['name' => 'Water ripple', 'pattern' => 5],
        'cat_eye' => ['name' => 'Cat eye', 'pattern' => 6],
        'horizon' => ['name' => 'Horizon', 'pattern' => 7],
    ];

    public const string DEFAULT = 'smooth';

    /** The border colour a duck gets when its viewer picks none: the house cyan. */
    public const string DEFAULT_COLOR = '#46e0f0';

    public const string COLOR_PATTERN = '/^#[0-9a-f]{6}$/';

    /**
     * The sheens a viewer can put on a duck at mint.
     *
     * @return list<string>
     */
    public static function closetFor(User $viewer): array
    {
        return array_keys(self::CATALOGUE);
    }

    /**
     * The closet as the mint panel lists it.
     *
     * @return list<array{key: string, name: string}>
     */
    public static function closetList(User $viewer): array
    {
        return array_map(fn (string $key) => ['key' => $key, 'name' => self::CATALOGUE[$key]['name']], self::closetFor($viewer));
    }

    public static function isColor(?string $color): bool
    {
        return $color !== null && preg_match(self::COLOR_PATTERN, $color) === 1;
    }

    /**
     * What a minted duck wears: its sheen and border colour, with the plain
     * look for a duck minted before sheens existed. Null for a duck that is
     * not minted: an unminted duck wears nothing.
     *
     * @return array{key: string, name: string, pattern: int, color: string}|null
     */
    public static function worn(DuckDesign $design): ?array
    {
        if ($design->number === null) {
            return null;
        }

        $key = isset(self::CATALOGUE[$design->sheen ?? '']) ? $design->sheen : self::DEFAULT;

        return [
            'key' => $key,
            'name' => self::CATALOGUE[$key]['name'],
            'pattern' => self::CATALOGUE[$key]['pattern'],
            'color' => self::isColor($design->outline_color) ? $design->outline_color : self::DEFAULT_COLOR,
        ];
    }
}
