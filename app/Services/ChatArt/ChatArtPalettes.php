<?php

namespace App\Services\ChatArt;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Which palettes a streamer's rounds draw from, and the streamer's own.
 *
 * Every round carries a copy of its palette, so editing or deleting a
 * palette never changes a round that is already collecting: the numbers on
 * screen keep meaning what chat was told. The built-in palettes are
 * palettes.json (D7), shared with the renderer.
 *
 * Settings keys on the integration row:
 * - `palette_mode`: random (from the enabled ones, never the same twice in a
 *   row when there is a choice), rotation (in order) or fixed (one palette).
 * - `palettes_enabled`: palette ids; empty or unknown falls back to every built-in.
 * - `fixed_palette`: the id the fixed mode uses.
 * - `own_palettes`: at most OWN_MAX of {id, name, colors}.
 */
final class ChatArtPalettes
{
    public const array MODES = ['random', 'rotation', 'fixed'];

    public const string DEFAULT_MODE = 'random';

    /** "A handful per streamer". */
    public const int OWN_MAX = 5;

    public const int COLORS_MIN = 2;

    /** Twelve numbers is as many as a viewer can read off the screen. */
    public const int COLORS_MAX = 12;

    public const int NAME_MAX = 30;

    /** Two colors closer than this in OKLab look the same in a stack. */
    public const float TOO_CLOSE = 0.06;

    /** OKLab lightness below this counts as a dark color. */
    public const float DARK = 0.4;

    private const string HEX = '/^#[0-9a-f]{6}$/';

    /** @return list<array{id: string, name: string, colors: list<string>}> */
    public static function builtIns(): array
    {
        return ChatArtCatalogue::palettes();
    }

    /**
     * Built-ins first, then the streamer's own.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array{id: string, name: string, colors: list<string>}>
     */
    public static function all(array $settings): array
    {
        return [...self::builtIns(), ...self::own($settings)];
    }

    /**
     * The streamer's own palettes, with anything malformed left out.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array{id: string, name: string, colors: list<string>}>
     */
    public static function own(array $settings): array
    {
        $own = is_array($settings['own_palettes'] ?? null) ? $settings['own_palettes'] : [];
        $valid = [];
        foreach ($own as $palette) {
            if (is_array($palette) && is_string($palette['id'] ?? null) && self::problems($palette) === []) {
                $valid[] = ['id' => $palette['id'], 'name' => (string) $palette['name'], 'colors' => array_values($palette['colors'])];
            }
        }

        return array_slice($valid, 0, self::OWN_MAX);
    }

    /**
     * The palettes rounds draw from, in the order the streamer sees them.
     * Never empty: nothing enabled (or only deleted ids) means every built-in.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array{id: string, name: string, colors: list<string>}>
     */
    public static function enabled(array $settings): array
    {
        $ids = is_array($settings['palettes_enabled'] ?? null) ? $settings['palettes_enabled'] : [];
        $enabled = array_values(array_filter(self::all($settings), fn (array $p) => in_array($p['id'], $ids, true)));

        return $enabled === [] ? self::builtIns() : $enabled;
    }

    /** @param  array<string, mixed>  $settings */
    public static function mode(array $settings): string
    {
        $mode = $settings['palette_mode'] ?? null;

        return in_array($mode, self::MODES, true) ? $mode : self::DEFAULT_MODE;
    }

    /**
     * The palette for the next round. `$turn` is the round row's palette
     * turn, which the rotation walks; the turn to store comes back with it.
     *
     * @param  array<string, mixed>  $settings
     * @param  callable(int, int): int  $randomInt
     * @return array{0: array{id: string, name: string, colors: list<string>}, 1: int}
     */
    public static function choose(array $settings, int $turn, ?string $currentId, callable $randomInt): array
    {
        $mode = self::mode($settings);

        if ($mode === 'fixed') {
            foreach (self::all($settings) as $palette) {
                if ($palette['id'] === ($settings['fixed_palette'] ?? null)) {
                    return [$palette, $turn];
                }
            }

            return [self::enabled($settings)[0], $turn];
        }

        $enabled = self::enabled($settings);
        if ($mode === 'rotation') {
            return [$enabled[$turn % count($enabled)], $turn + 1];
        }

        // Random, never the palette chat just had when there is another.
        $pool = count($enabled) > 1
            ? array_values(array_filter($enabled, fn (array $p) => $p['id'] !== $currentId))
            : $enabled;

        return [$pool[$randomInt(0, count($pool) - 1)], $turn];
    }

    /**
     * Why a palette cannot be saved, as sentences for the form. Empty when it can.
     *
     * @param  array<string, mixed>  $palette
     * @return list<string>
     */
    public static function problems(array $palette): array
    {
        $problems = [];
        $name = $palette['name'] ?? null;
        if (! is_string($name) || trim($name) === '' || mb_strlen($name) > self::NAME_MAX) {
            $problems[] = 'Give the palette a name of up to '.self::NAME_MAX.' characters.';
        }
        $colors = $palette['colors'] ?? null;
        if (! is_array($colors) || ! array_is_list($colors) || count($colors) < self::COLORS_MIN || count($colors) > self::COLORS_MAX) {
            $problems[] = 'A palette has '.self::COLORS_MIN.' to '.self::COLORS_MAX.' colors.';
        } elseif (array_filter($colors, fn ($c) => ! is_string($c) || preg_match(self::HEX, $c) !== 1) !== []) {
            $problems[] = 'Every color is a hex color like #ff006e.';
        }

        return $problems;
    }

    /**
     * What may look wrong on stream, as sentences. The palette still saves:
     * these are a streamer's call, not errors.
     *
     * @param  list<string>  $colors  valid #rrggbb colors
     * @param  string|null  $blend  the overlay's blend mode control, when known
     * @return list<string>
     */
    public static function warnings(array $colors, ?string $blend): array
    {
        $warnings = [];
        $labs = array_map(self::oklab(...), $colors);

        $close = [];
        for ($i = 0; $i < count($labs); $i++) {
            for ($j = $i + 1; $j < count($labs); $j++) {
                if (self::distance($labs[$i], $labs[$j]) < self::TOO_CLOSE) {
                    $close[] = ($i + 1).' and '.($j + 1);
                }
            }
        }
        if ($close !== []) {
            $warnings[] = 'Colors '.implode(', ', $close).' look almost the same, so chat cannot tell them apart in the stack.';
        }

        $dark = count(array_filter($labs, fn (array $lab) => $lab[0] < self::DARK));
        if (in_array($blend, ['difference', 'screen'], true) && $dark * 2 > count($labs)) {
            $mode = $blend === 'difference' ? 'Difference' : 'Screen';
            $warnings[] = "Most of these colors are dark, and your overlay blends with {$mode}, where dark colors barely show. Lighter colors, or another blend mode in the designer, will show more.";
        }

        return $warnings;
    }

    /**
     * A new own palette, or an edit of one. Returns the saved palette.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $input  name and colors
     * @return array{0: array<string, mixed>, 1: array{id: string, name: string, colors: list<string>}}
     *
     * @throws ValidationException
     */
    public static function withOwn(array $settings, ?string $id, array $input): array
    {
        $palette = [
            'name' => is_string($input['name'] ?? null) ? trim($input['name']) : null,
            'colors' => is_array($input['colors'] ?? null) ? array_map(fn ($c) => is_string($c) ? strtolower(trim($c)) : $c, $input['colors']) : null,
        ];
        $problems = self::problems($palette);
        if ($problems !== []) {
            throw ValidationException::withMessages(['palette' => $problems]);
        }

        $own = self::own($settings);
        if ($id === null) {
            if (count($own) >= self::OWN_MAX) {
                throw ValidationException::withMessages(['palette' => 'You have '.self::OWN_MAX.' palettes already. Delete one to make room.']);
            }
            $saved = ['id' => 'own-'.Str::lower(Str::random(8)), ...$palette];
            $own[] = $saved;
            // A new palette joins the rounds at once: that is why it was made.
            $enabledIds = array_column(self::enabled($settings), 'id');
            $settings['palettes_enabled'] = [...$enabledIds, $saved['id']];
        } else {
            $index = array_search($id, array_column($own, 'id'), true);
            if ($index === false) {
                throw ValidationException::withMessages(['palette' => 'That palette is gone. Reload the page.']);
            }
            $saved = ['id' => $id, ...$palette];
            $own[$index] = $saved;
        }
        $settings['own_palettes'] = $own;

        return [$settings, $saved];
    }

    /**
     * Settings without one own palette. Rounds already using it keep their copy.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function withoutOwn(array $settings, string $id): array
    {
        $settings['own_palettes'] = array_values(array_filter(self::own($settings), fn (array $p) => $p['id'] !== $id));
        $enabled = is_array($settings['palettes_enabled'] ?? null) ? $settings['palettes_enabled'] : [];
        $settings['palettes_enabled'] = array_values(array_filter($enabled, fn ($e) => $e !== $id));
        if (($settings['fixed_palette'] ?? null) === $id) {
            unset($settings['fixed_palette']);
        }

        return $settings;
    }

    /**
     * Settings with a new mode, enabled list and fixed palette.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<mixed>  $enabled
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function withChoice(array $settings, string $mode, array $enabled, ?string $fixed): array
    {
        $ids = array_column(self::all($settings), 'id');
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['palette_mode' => 'Pick random, in order or always the same.']);
        }
        $enabled = array_values(array_unique(array_filter($enabled, fn ($id) => in_array($id, $ids, true))));
        if ($mode !== 'fixed' && $enabled === []) {
            throw ValidationException::withMessages(['palettes_enabled' => 'Switch on at least one palette.']);
        }
        if ($mode === 'fixed' && ! in_array($fixed, $ids, true)) {
            throw ValidationException::withMessages(['fixed_palette' => 'Pick the palette every round uses.']);
        }

        $settings['palette_mode'] = $mode;
        if ($enabled !== []) {
            $settings['palettes_enabled'] = $enabled;
        }
        if ($fixed !== null && in_array($fixed, $ids, true)) {
            $settings['fixed_palette'] = $fixed;
        }

        return $settings;
    }

    /** @return array{0: float, 1: float, 2: float} OKLab L, a, b */
    private static function oklab(string $hex): array
    {
        $lin = function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = [$lin(substr($hex, 1, 2)), $lin(substr($hex, 3, 2)), $lin(substr($hex, 5, 2))];

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }

    /** @param  array{0: float, 1: float, 2: float}  $a  @param  array{0: float, 1: float, 2: float}  $b */
    private static function distance(array $a, array $b): float
    {
        return sqrt(($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2);
    }
}
