<?php

namespace App\Services\Ducks;

/**
 * What a valid duck design is: a colour per region and the duck template's
 * switches, nothing else. The server half of `DuckDesign` in
 * resources/js/ducks/duckSprites.ts; DuckDesignTest holds the two lists
 * below to that file, so a switch added there without a rule here fails.
 *
 * No pixels, no marks, no outline, no text: a design that names a `preset`
 * gets that built-in's marks and outline when drawn, and can never carry its
 * own. That is what makes a design unable to draw a symbol.
 */
final class DuckDesignRules
{
    /** Regions every design colours. */
    public const REQUIRED_COLOURS = ['H', 'K', 'N', 'R', 'F', 'W', 'S', 'T', 'B'];

    /** Regions a design may colour: head patch and eye. */
    public const OPTIONAL_COLOURS = ['P', 'E'];

    /** The head patches the template knows (PATCH in duckSprites.ts), in its order. */
    public const PATCHES = [
        'eyeband', 'crescent', 'bigwhite', 'spot', 'nape', 'harlequin', 'hood',
        'cheekdark', 'mandarin', 'face', 'neckstripe', 'whitecheek', 'wood',
    ];

    public const CRESTS = ['tuft', 'slick', 'big'];

    public const TAILS = ['long', 'stiff'];

    public const FLAGS = ['big', 'knob', 'longbill', 'bigbill', 'sail'];

    /** The 27 built-ins a design may start from (SPECIES keys in duckSprites.ts), in species order. */
    public const PRESETS = [
        'american_black', 'american_wigeon', 'whistling', 'black_scoter', 'bw_teal', 'bufflehead',
        'canvasback', 'cinnamon', 'eider', 'goldeneye', 'eurasian_wigeon', 'gadwall', 'scaup',
        'gw_teal', 'harlequin', 'hooded', 'longtailed', 'mallard', 'mandarin', 'muscovy', 'pintail',
        'shoveler', 'pekin', 'redhead', 'ruddy', 'tufted', 'wood',
    ];

    /**
     * Everything wrong with a design, as sentences. Empty means valid.
     *
     * @param  array<mixed>  $design
     * @return list<string>
     */
    public static function problems(array $design): array
    {
        $problems = [];
        $allowed = [...self::REQUIRED_COLOURS, ...self::OPTIONAL_COLOURS, 'patch', 'crest', 'tail', ...self::FLAGS, 'preset'];

        foreach (array_keys($design) as $key) {
            if (! in_array($key, $allowed, true)) {
                $problems[] = "A design has no \"{$key}\".";
            }
        }

        foreach (self::REQUIRED_COLOURS as $region) {
            if (! array_key_exists($region, $design)) {
                $problems[] = "The design needs a colour for {$region}.";
            } elseif (! self::isColour($design[$region])) {
                $problems[] = "{$region} must be a colour like #1d1d1d.";
            }
        }

        foreach (self::OPTIONAL_COLOURS as $region) {
            if (array_key_exists($region, $design) && ! self::isColour($design[$region])) {
                $problems[] = "{$region} must be a colour like #1d1d1d.";
            }
        }

        foreach (['patch' => self::PATCHES, 'crest' => self::CRESTS, 'tail' => self::TAILS, 'preset' => self::PRESETS] as $key => $choices) {
            if (array_key_exists($key, $design) && ! in_array($design[$key], $choices, true)) {
                $problems[] = "{$key} must be one of: ".implode(', ', $choices).'.';
            }
        }

        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $design) && ! is_bool($design[$flag])) {
                $problems[] = "{$flag} must be true or false.";
            }
        }

        return $problems;
    }

    private static function isColour(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }
}
