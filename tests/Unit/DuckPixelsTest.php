<?php

use App\Services\Ducks\DuckPixels;
use App\Services\OgImageService;
use Illuminate\Support\Facades\View;
use Symfony\Component\Process\Process;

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

test('the share card template is well-formed SVG with the duck in its group', function () {
    $runs = [['x' => 3, 'y' => 18, 'w' => 4, 'c' => '#ec4899'], ['x' => 25, 'y' => 6, 'w' => 1, 'c' => '#111111']];

    $svg = simplexml_load_string(View::make('og.duck', ['runs' => $runs])->render());
    expect($svg)->not->toBeFalse();

    $svg->registerXPathNamespace('s', 'http://www.w3.org/2000/svg');
    $duck = $svg->xpath('//s:g[@id="duck"]')[0];
    $rects = $svg->xpath('//s:g[@id="duck"]/s:rect');
    expect((string) $duck['transform'])->toBe('translate(344,66) scale(16)')
        ->and($rects)->toHaveCount(2)
        ->and((string) $rects[0]['fill'])->toBe('#ec4899')
        ->and($svg->xpath('//s:text'))->not->toBeEmpty();
});

test('a saved duck renders to a 1200x630 card where resvg is installed', function () {
    try {
        $probe = new Process([(string) (env('RESVG_BIN') ?: 'resvg'), '--version']);
        $probe->run();
        $available = $probe->isSuccessful();
    } catch (Throwable) {
        $available = false;
    }
    if (! $available) {
        $this->markTestSkipped('resvg is not installed here (CI); the app image has it.');
    }

    $url = app(OgImageService::class)->urlForDuck(duckPixelsFixture()['cases'][18]['design']);

    expect($url)->toMatch('#^/og/[0-9a-f]{64}\.png$#')
        ->and(array_slice(getimagesize(public_path(ltrim($url, '/'))), 0, 2))->toBe([1200, 630]);
});

test('a grid is 20 rows of 32', function () {
    $grid = DuckPixels::draw(duckPixelsFixture()['cases'][0]['design']);

    expect($grid)->toHaveCount(DuckPixels::HEIGHT);
    foreach ($grid as $row) {
        expect($row)->toHaveCount(DuckPixels::WIDTH);
    }
});
