<?php

namespace App\Services\Ducks;

/**
 * A duck design as its 20 x 32 grid of colours, on the server: the PHP twin
 * of designPixels() in resources/js/ducks/duckSprites.ts, for the share card
 * of a saved duck (DuckCard). The browser draws every duck anyone sees on a
 * page or a pond; this exists only because a link preview is an image a
 * crawler fetches, and a crawler runs no JavaScript.
 *
 * Kept in step by fixture, not by care: DuckPixelsTest draws every case in
 * resources/js/ducks/duckPixels.fixtures.json and compares fingerprints with
 * what the TypeScript drew (duckPixels.fixtures.test.ts holds the other side).
 * A change to the drawing in either file without the other fails one of them.
 */
final class DuckPixels
{
    public const WIDTH = 32;

    public const HEIGHT = 20;

    private const OUTLINE = '#120c09';

    private const EYE = '#111111';

    /**
     * What only a preset brings: single-pixel marks and a non-standard outline
     * (SPECIES in duckSprites.ts, generated from it, held by the fixture).
     */
    private const PRESET_DETAILS = [
        'american_wigeon' => ['marks' => [[6, 15, '#f7f7f2'], [6, 16, '#f7f7f2']]],
        'bw_teal' => ['marks' => [[6, 15, '#f7f7f2']]],
        'goldeneye' => ['marks' => [[10, 14, '#ffffff'], [12, 14, '#ffffff']]],
        'eurasian_wigeon' => ['marks' => [[6, 15, '#f7f7f2']]],
        'gw_teal' => ['marks' => [[19, 13, '#ffffff'], [19, 14, '#ffffff']]],
        'harlequin' => ['marks' => [[21, 13, '#ffffff'], [21, 14, '#ffffff'], [9, 13, '#ffffff'], [16, 12, '#ffffff']]],
        'hooded' => ['marks' => [[20, 14, '#1d1d1d'], [20, 15, '#1d1d1d']]],
        'mallard' => ['marks' => [[4, 11, '#1d1d1d']]],
        'muscovy' => ['marks' => [[14, 15, '#f2f2ee'], [15, 15, '#f2f2ee'], [16, 16, '#f2f2ee'], [9, 13, '#f2f2ee']]],
        'pekin' => ['out' => '#7a6e5e'],
        'wood' => ['marks' => [[20, 14, '#ffffff'], [20, 15, '#1d1d1d']]],
    ];

    private const CREST = [
        'tuft' => [[19, 5], [19, 6], [18, 6], [20, 4], [18, 7]],
        'slick' => [[19, 6], [18, 7], [19, 7], [17, 7], [20, 5], [18, 8]],
    ];

    private const TAIL = [
        'base' => [[1, 11], [2, 11], [1, 12], [2, 12], [3, 12], [3, 13], [4, 13]],
        'long' => [[0, 9], [0, 10], [1, 10], [0, 8]],
        'stiff' => [[2, 9], [3, 9], [2, 10], [3, 10], [3, 11], [4, 11]],
    ];

    private const BILL = [[28, 7], [29, 7], [30, 7], [28, 8], [29, 8], [30, 8], [31, 8]];

    private const BIG_BILL = [[28, 7], [29, 7], [30, 7], [28, 8], [29, 8], [30, 8], [31, 8], [28, 9], [29, 9], [30, 9], [31, 9]];

    private const SAIL = [[15, 11], [16, 11], [16, 10], [15, 12], [16, 12], [17, 12]];

    /**
     * @param  array<string, mixed>  $design  a design DuckDesignRules accepts
     * @return list<list<string|null>> rows top to bottom, null = transparent
     */
    public static function draw(array $design): array
    {
        $preset = self::PRESET_DETAILS[$design['preset'] ?? ''] ?? [];
        $crestName = $design['crest'] ?? null;
        $patch = $design['patch'] ?? null;
        $hr = ! empty($design['big']) ? 4.4 : 3.8;
        $hx = 24;
        $hy = 7;
        $crestSet = [];
        foreach ($crestName !== null && $crestName !== 'big' ? self::CREST[$crestName] : [] as [$cx, $cy]) {
            $crestSet["{$cx},{$cy}"] = true;
        }

        /** @var list<list<string|null>> $g */
        $g = array_fill(0, self::HEIGHT, array_fill(0, self::WIDTH, null));

        for ($y = 0; $y < self::HEIGHT; $y++) {
            for ($x = 0; $x < self::WIDTH; $x++) {
                $body = ($x - 14) ** 2 / 11.5 ** 2 + ($y - 16) ** 2 / 25 <= 1 && $y <= 18;
                $head = ($x - $hx) ** 2 + ($y - $hy) ** 2 <= $hr * $hr;
                $neck = $x >= 21 && $x <= 25 && $y >= 9 && $y <= 13;
                $crest = isset($crestSet["{$x},{$y}"]);
                if ($crestName === 'big') {
                    $crest = $crest || (($x - 21) ** 2 / 25 + ($y - 5) ** 2 / 12.25 <= 1 && $y <= 9);
                }
                $r = null;
                if ($head || $crest || ($neck && $y <= 10)) {
                    $r = $y <= $hy - 2 ? 'K' : 'H';
                } elseif ($neck && $y === 11) {
                    $r = 'N';
                } elseif ($body || $neck) {
                    if ($x >= 20) {
                        $r = 'R';
                    } elseif ($x <= 5) {
                        $r = 'T';
                    } elseif ($y <= 14) {
                        $r = $y === 14 && $x >= 12 && $x <= 15 ? 'S' : 'W';
                    } else {
                        $r = 'F';
                    }
                }
                if (($r === 'H' || $r === 'K') && $patch !== null && self::inPatch($patch, $x, $y)) {
                    $r = 'P';
                }
                $g[$y][$x] = $r;
            }
        }

        foreach ([...self::TAIL['base'], ...(isset($design['tail']) ? self::TAIL[$design['tail']] : [])] as [$x, $y]) {
            $g[$y][$x] ??= 'T';
        }

        $bill = ! empty($design['bigbill']) ? self::BIG_BILL : self::BILL;
        if (! empty($design['longbill'])) {
            array_push($bill, [28, 6], [31, 7]);
        }
        if (! empty($design['knob'])) {
            array_push($bill, [28, 6], [29, 6]);
        }
        foreach ($bill as [$x, $y]) {
            $g[$y][$x] = 'B';
        }
        if (! empty($design['sail'])) {
            foreach (self::SAIL as [$x, $y]) {
                $g[$y][$x] = 'S';
            }
        }
        $g[6][25] = 'E';

        $px = array_fill(0, self::HEIGHT, array_fill(0, self::WIDTH, null));
        for ($y = 0; $y < self::HEIGHT; $y++) {
            for ($x = 0; $x < self::WIDTH; $x++) {
                $r = $g[$y][$x];
                if ($r === null) {
                    continue;
                }
                $c = $r === 'E' ? ($design['E'] ?? self::EYE) : ($design[$r] ?? $design['F']);
                if ($r === 'F' && $y >= 18) {
                    $c = self::shade($c, 0.82);
                }
                if ($r === 'W' && $y === 12) {
                    $c = self::shade($c, 1.12);
                }
                $px[$y][$x] = $c;
            }
        }
        foreach ($preset['marks'] ?? [] as [$x, $y, $c]) {
            if (($g[$y][$x] ?? null) !== null) {
                $px[$y][$x] = $c;
            }
        }

        $out = $preset['out'] ?? self::OUTLINE;
        for ($y = 0; $y < self::HEIGHT; $y++) {
            for ($x = 0; $x < self::WIDTH; $x++) {
                if ($g[$y][$x] !== null || $y > 18) {
                    continue;
                }
                foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                    $yy = $y + $dy;
                    $xx = $x + $dx;
                    if ($yy >= 0 && $yy < self::HEIGHT && $xx >= 0 && $xx < self::WIDTH && $g[$yy][$xx] !== null) {
                        $px[$y][$x] = $out;
                        break;
                    }
                }
            }
        }

        return $px;
    }

    /** PATCH in duckSprites.ts. */
    private static function inPatch(string $patch, int $x, int $y): bool
    {
        return match ($patch) {
            'eyeband' => $x >= 21 && $x <= 26 && $y >= 6 && $y <= 7,
            'crescent' => ($x === 26 || $x === 27) && $y >= 8 && $y <= 9,
            'bigwhite' => $x >= 20 && $x <= 24 && $y >= 4 && $y <= 8,
            'spot' => (($x === 26 || $x === 27) && $y === 8) || ($x === 26 && $y === 9),
            'nape' => $x <= 22 && $y >= 7 && $y <= 9,
            'harlequin' => ($x === 27 && $y === 8) || ($x === 22 && ($y === 6 || $y === 7)) || ($x === 24 && $y === 4),
            'hood' => $x >= 18 && $x <= 23 && $y >= 3 && $y <= 7,
            'cheekdark' => $x >= 21 && $x <= 24 && $y >= 7 && $y <= 9,
            'mandarin' => $x >= 20 && $x <= 25 && $y >= 4 && $y <= 5,
            'face' => $x >= 24 && $y >= 5 && $y <= 9,
            'neckstripe' => $x === 21 && $y >= 6 && $y <= 10,
            'whitecheek' => $x >= 21 && $x <= 27 && $y >= 7 && $y <= 9,
            'wood' => ($y === 4 && $x >= 21) || ($y === 8 && $x >= 21 && $x <= 24),
            default => false,
        };
    }

    /** shade() in duckSprites.ts; floor(v + 0.5) is how Math.round rounds. */
    private static function shade(string $hex, float $f): string
    {
        $n = (int) hexdec(substr($hex, 1));
        $clamp = fn (int $v): int => max(0, min(255, (int) floor($v * $f + 0.5)));

        return sprintf('#%02x%02x%02x', $clamp($n >> 16), $clamp(($n >> 8) & 255), $clamp($n & 255));
    }
}
