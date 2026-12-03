<?php

use App\Services\Ducks\DuckPixels;

/*
 * The server's duck drawing (share cards) must draw exactly what the browser
 * draws. The fixture is shared with duckPixels.fixtures.test.ts, which checks
 * the TypeScript side against the same fingerprints.
 */

function duckPixelsFixture(): array
{
    return json_decode((string) file_get_contents(base_path('resources/js/ducks/duckPixels.fixtures.json')), true);
}

/** FNV-1a over the JSON of the grid, as the Vitest side computes it. */
function duckFingerprint(array $grid): string
{
    $s = json_encode($grid, JSON_UNESCAPED_SLASHES);
    $h = 0x811C9DC5;
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $h ^= ord($s[$i]);
        $h = ($h * 0x01000193) & 0xFFFFFFFF;
    }

    return str_pad(dechex($h), 8, '0', STR_PAD_LEFT);
}

test('draws every fixture design exactly as the browser does', function () {
    $cases = duckPixelsFixture()['cases'];
    expect($cases)->toHaveCount(31);

    foreach ($cases as $i => $case) {
        expect(duckFingerprint(DuckPixels::draw($case['design'])))->toBe($case['fingerprint'], "case {$i}");
    }
});

test('a grid is 20 rows of 32', function () {
    $grid = DuckPixels::draw(duckPixelsFixture()['cases'][0]['design']);

    expect($grid)->toHaveCount(DuckPixels::HEIGHT);
    foreach ($grid as $row) {
        expect($row)->toHaveCount(DuckPixels::WIDTH);
    }
});
